<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShipmentResource;
use App\Models\PodDriver;
use App\Models\PodLocationPing;
use App\Models\PodPhoto;
use App\Models\PodShipment;
use App\Models\PodSosAlert;
use App\Models\PodTracking;
use App\Services\DriverBehaviorService;
use App\Services\TripMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Endpoint untuk TMS (sistem terpisah — repo lain, bukan bagian aplikasi
 * ini) memantau posisi driver DAN (sejak shipments()/shipmentDetail())
 * modul "Pengiriman" TMS — daftar & detail shipment lintas driver termasuk
 * foto bukti/tanda tangan. Diamankan API key server-to-server (middleware
 * tms.apikey), BUKAN token driver (Sanctum) — konsumennya sistem lain,
 * bukan pengguna manusia yang login.
 */
class TmsController extends Controller
{
    /** Jendela (menit) ping terakhir agar shipment pasca-bongkar masih dianggap dalam perjalanan pulang. */
    private const RETURN_LEG_WINDOW_MINUTES = 30;

    /**
     * Driver dianggap "standby" (aktif & bisa dipantau) hanya kalau token
     * login-nya benar-benar terpakai baru-baru ini — bukan cuma "punya token
     * yang belum di-revoke" (bisa saja login lalu ditinggal berhari-hari
     * tanpa logout). last_used_at null berarti token baru dibuat & belum
     * pernah dipakai untuk request terautentikasi — dalam kasus itu pakai
     * created_at sebagai acuan supaya driver yang BARU SAJA login tidak
     * langsung tersaring keluar sebelum request pertamanya masuk.
     */
    private const STANDBY_ACTIVITY_TIMEOUT_HOURS = 4;

    public function __construct(private readonly DriverBehaviorService $behavior, private readonly TripMetricsService $tripMetrics) {}

    /**
     * GET /api/tms/fleet-positions — posisi terakhir SEMUA driver yang
     * relevan untuk fleet monitoring, lintas SEMUA driver (beda dari
     * ShipmentController::index yang di-scope ke satu driver login). Dua
     * kelompok, dibedakan lewat `status`/`source`:
     *
     * 1. Driver dengan shipment aktif (sudah "Mulai", belum "Selesai") —
     *    `status` = milestone terakhir (mis. "tiba_terminal"), `source`:
     *    - "live": dari jejak GPS berkelanjutan (pod_location_pings). Ini
     *      HANYA terekam selama app driver aktif/terbuka di layar shipment
     *      (foreground) — kalau app diminimize/ditutup, rekaman berhenti,
     *      jadi titik "live" paling baru bisa saja beberapa menit yang
     *      lalu, bukan benar-benar real-time.
     *    - "milestone": belum ada jejak berkelanjutan sama sekali untuk
     *      shipment ini — fallback ke titik tracking milestone terakhir,
     *      yang bisa jauh lebih basi.
     * 2. Driver "standby" — akun aktif, TIDAK sedang bawa shipment, DAN
     *    token login-nya masih aktif dipakai dalam
     *    STANDBY_ACTIVITY_TIMEOUT_HOURS terakhir (bukan cuma "belum
     *    di-revoke" — lihat dokumentasi konstanta di atas). `status` =
     *    "standby", `latitude`/`longitude`/`source` = null, karena app
     *    tidak merekam lokasi sama sekali sebelum ada shipment berjalan
     *    (lihat ShipmentDetailScreen::_startTrackingIfNeeded di mobile —
     *    tracking baru mulai begitu layar shipment aktif dibuka).
     *
     * Field behavior driver (lihat konstanta terkait di atas untuk ambang &
     * catatan keterbatasan masing-masing): `current_speed_kmh`/`is_speeding`,
     * `driving_minutes`/`is_excessive_driving` (shipment yang sedang
     * berjalan saja), `driving_minutes_today`/`is_excessive_driving_today`
     * (akumulasi LINTAS shipment hari ini, lihat cumulativeDrivingMinutesToday
     * — TERSEDIA juga untuk driver standby, beda dari field lain di bawah ini),
     * `stops` (array titik henti berlebihan). Sisanya null/false/[] untuk
     * driver standby (belum ada data posisi/jejak apa pun sebelum shipment
     * berjalan).
     */
    public function fleetPositions()
    {
        $inTransitShipments = PodShipment::query()
            ->with(['driver', 'tracking', 'locationPings', 'appLifecycleEvents'])
            ->whereHas('tracking')
            // Belum sampai di pool. Setelah 'selesai' (bongkar tuntas) truk masih di jalan pulang: tetap tampil
            // selama aplikasi driver masih melaporkan lokasi (ping dalam RETURN_LEG_WINDOW_MINUTES terakhir).
            // Tanpa ping baru (klien lama yang tak punya tahap pool, atau aplikasi sudah ditutup) → dianggap selesai.
            ->whereDoesntHave('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SAMPAI_POOL))
            ->where(function ($q) {
                $q->whereDoesntHave('tracking', fn ($t) => $t->where('status', PodTracking::STATUS_SELESAI))
                    ->orWhereHas('locationPings', fn ($p) => $p->where('recorded_at', '>=', now()->subMinutes(self::RETURN_LEG_WINDOW_MINUTES)));
            })
            ->get();

        $positions = $inTransitShipments
            ->map(function (PodShipment $shipment) {
                $latestPing = $shipment->locationPings->last();
                $latestTracking = $shipment->tracking->last();
                $position = $latestPing ?? $latestTracking;

                if ($position === null) {
                    return null;
                }

                // Speed cuma pernah tersedia dari jejak GPS berkelanjutan
                // (pod_location_pings) — titik milestone (pod_tracking) tidak
                // pernah punya speed_kmh sama sekali.
                $currentSpeedKmh = $latestPing?->speed_kmh;
                $isSpeeding = $currentSpeedKmh !== null && (float) $currentSpeedKmh > DriverBehaviorService::SPEED_LIMIT_KMH;

                $mulaiTracking = $shipment->tracking->firstWhere('status', PodTracking::STATUS_MULAI);
                // absolute: true wajib eksplisit — Carbon::diffInMinutes() TIDAK
                // absolute secara default, dan urutan argumen di sini (now()
                // dipanggil dari titik MASA LALU) menghasilkan nilai negatif kalau
                // tidak dipaksa absolut.
                $drivingMinutes = $mulaiTracking ? now()->diffInMinutes($mulaiTracking->recorded_at, absolute: true) : null;
                $drivingMinutesToday = $shipment->pod_driver_id
                    ? $this->cumulativeDrivingMinutesToday($shipment->pod_driver_id)
                    : 0;
                $restHoursBeforeShift = $mulaiTracking && $shipment->pod_driver_id
                    ? $this->behavior->hoursSinceLastCompletedShift($shipment->pod_driver_id, $shipment->id, $mulaiTracking->recorded_at)
                    : null;

                return [
                    'id_dsd' => $shipment->syop_id_dsd,
                    'nomor_do' => $shipment->nomor_do,
                    // Dipakai TMS (App\Modules\FleetMonitoring\Services\FleetMonitoringService)
                    // untuk cross-reference posisi live ke Fleet::legalDocs() lewat
                    // nomor polisi — sebelumnya tidak diekspos sama sekali, TMS tidak
                    // punya cara menghubungkan "driver ini sedang jalan" ke "kendaraan
                    // ini dokumennya kedaluwarsa".
                    'kendaraan_plat' => $shipment->kendaraan_plat,
                    'driver' => [
                        // syop_driver_id: dipakai konsumen (TMS) buat cross-reference
                        // ke tabel driver lokal mereka sendiri (yang juga disinkron
                        // dari sumber SYOP yang sama) — bukan primary key OSPOD.
                        'syop_driver_id' => $shipment->driver?->syop_driver_id,
                        'nama' => $shipment->driver?->nama,
                        'no_telepon' => $shipment->driver?->no_telepon,
                    ],
                    // 'selesai' di sini berarti sudah selesai bongkar tetapi belum sampai pool → "perjalanan pulang".
                    'status' => $latestTracking?->status === PodTracking::STATUS_SELESAI ? 'perjalanan_pulang' : $latestTracking?->status,
                    // BUKAN (float) cast — nilai desimal string dari Eloquent
                    // (mis. "-6.1600000") sudah bersih; cast ke PHP float lalu
                    // di-json_encode bisa memunculkan noise representasi
                    // biner (mis. "-6.160000000000000142...").
                    'latitude' => $position->latitude,
                    'longitude' => $position->longitude,
                    'recorded_at' => $position->recorded_at,
                    'source' => $latestPing ? 'live' : 'milestone',
                    'current_speed_kmh' => $currentSpeedKmh,
                    'is_speeding' => $isSpeeding,
                    'driving_minutes' => $drivingMinutes,
                    'is_excessive_driving' => $drivingMinutes !== null && $drivingMinutes > DriverBehaviorService::MAX_CONTINUOUS_DRIVING_HOURS * 60,
                    // Akumulasi lintas SEMUA shipment driver ini hari ini (lihat
                    // MAX_DAILY_DRIVING_HOURS) — beda dari driving_minutes di atas
                    // yang cuma shipment yang sedang berjalan.
                    'driving_minutes_today' => $drivingMinutesToday,
                    'is_excessive_driving_today' => $drivingMinutesToday > DriverBehaviorService::MAX_DAILY_DRIVING_HOURS * 60,
                    // Titik henti (lihat EXCESSIVE_STOP_MINUTES) — dihitung dari
                    // SELURUH jejak shipment ini (bukan cuma 20 titik terakhir di
                    // 'trail' di bawah), supaya berhenti lama di awal perjalanan
                    // tidak hilang begitu ada banyak titik baru sesudahnya.
                    'stops' => $this->behavior->detectExcessiveStops($shipment->locationPings, $shipment->appLifecycleEvents),
                    // Rem/gas mendadak (lihat HARSH_EVENT_MIN_SPEED_DELTA_KMH/
                    // HARSH_EVENT_MAX_GAP_SECONDS untuk batasan sampling).
                    'harsh_driving_events' => $this->behavior->detectHarshDrivingEvents($shipment->locationPings),
                    // Sedang mengemudi di jam rawan kantuk (lihat
                    // NIGHT_DRIVING_START_HOUR/END_HOUR) — dinilai dari posisi
                    // TERKINI, bukan seluruh durasi shipment.
                    'is_night_driving' => $this->behavior->isNightDriving($position->recorded_at),
                    // Jeda istirahat SEBELUM shift ini dimulai (lihat
                    // MIN_REST_HOURS_BETWEEN_SHIFTS) — null kalau tidak ada
                    // shipment 'selesai' sebelumnya yang tercatat (data belum
                    // cukup, BUKAN berarti istirahatnya cukup/kurang).
                    'rest_hours_before_shift' => $restHoursBeforeShift,
                    'is_insufficient_rest' => $restHoursBeforeShift !== null
                        && $restHoursBeforeShift < DriverBehaviorService::MIN_REST_HOURS_BETWEEN_SHIFTS,
                    // Jejak beberapa titik terakhir (bukan cuma posisi terkini) —
                    // dipakai TMS gambar polyline rute yang sudah dilalui. Dibatasi
                    // 20 titik terakhir supaya payload tetap ringan; kosong kalau
                    // belum ada jejak GPS berkelanjutan sama sekali (posisi masih
                    // fallback ke milestone).
                    'trail' => $shipment->locationPings
                        ->slice(-20)
                        ->values()
                        ->map(fn (PodLocationPing $ping) => [
                            'latitude' => $ping->latitude,
                            'longitude' => $ping->longitude,
                            'speed_kmh' => $ping->speed_kmh,
                            'is_speeding' => $ping->speed_kmh !== null && (float) $ping->speed_kmh > DriverBehaviorService::SPEED_LIMIT_KMH,
                        ]),
                ];
            })
            ->filter()
            ->values();

        $activeDriverIds = $inTransitShipments->pluck('pod_driver_id')->unique();

        $activityCutoff = now()->subHours(self::STANDBY_ACTIVITY_TIMEOUT_HOURS);

        $standby = PodDriver::query()
            ->where('is_active', true)
            ->whereNotIn('id', $activeDriverIds)
            ->whereHas('tokens', function ($query) use ($activityCutoff) {
                $query->where('last_used_at', '>=', $activityCutoff)
                    ->orWhere(function ($query) use ($activityCutoff) {
                        $query->whereNull('last_used_at')->where('created_at', '>=', $activityCutoff);
                    });
            })
            ->get()
            ->map(function (PodDriver $driver) {
                // Driver standby BISA SAJA sudah mengemudi lama hari ini lewat
                // shipment SEBELUMNYA yang sudah selesai (lihat
                // cumulativeDrivingMinutesToday) — tetap dihitung, BUKAN 0
                // begitu saja, karena justru itu skenario paling relevan buat
                // MAX_DAILY_DRIVING_HOURS (driver sudah lelah tapi kelihatan
                // "standby"/available di dispatcher).
                $drivingMinutesToday = $this->cumulativeDrivingMinutesToday($driver->id);
                // Beda dari rest_hours_before_shift pada shipment aktif (angka
                // TETAP, fakta historis) — ini TERUS bertambah tiap poll
                // selama driver belum mulai shipment baru, lihat
                // hoursSinceLastCompletedShift.
                $restHoursSinceLastShift = $this->behavior->hoursSinceLastCompletedShift($driver->id, null, now());

                return [
                    'id_dsd' => null,
                    'nomor_do' => null,
                    'driver' => [
                        'syop_driver_id' => $driver->syop_driver_id,
                        'nama' => $driver->nama,
                        'no_telepon' => $driver->no_telepon,
                    ],
                    'status' => 'standby',
                    'latitude' => null,
                    'longitude' => null,
                    'recorded_at' => null,
                    'source' => null,
                    'current_speed_kmh' => null,
                    'is_speeding' => false,
                    'driving_minutes' => null,
                    'is_excessive_driving' => false,
                    'driving_minutes_today' => $drivingMinutesToday,
                    'is_excessive_driving_today' => $drivingMinutesToday > DriverBehaviorService::MAX_DAILY_DRIVING_HOURS * 60,
                    'stops' => [],
                    'harsh_driving_events' => [],
                    'is_night_driving' => false,
                    'rest_hours_before_shift' => $restHoursSinceLastShift,
                    'is_insufficient_rest' => $restHoursSinceLastShift !== null
                        && $restHoursSinceLastShift < DriverBehaviorService::MIN_REST_HOURS_BETWEEN_SHIFTS,
                    'trail' => [],
                ];
            });

        return response()->json(['data' => $positions->concat($standby)->values()]);
    }

    /**
     * Jumlah menit mengemudi driver ini HARI INI, dijumlahkan lintas SEMUA
     * shipment-nya (bukan cuma yang sedang berjalan) — lihat
     * MAX_DAILY_DRIVING_HOURS. "Hari ini" = milestone 'mulai' shipment itu
     * terjadi hari ini (zona waktu app, APP_TIMEZONE=Asia/Jakarta) — shipment
     * yang mulai KEMARIN tapi baru selesai hari ini TIDAK ikut terhitung di
     * SINI (driving_minutes per-shipment di atas tetap menangkapnya via jalur
     * lain), supaya tidak dobel-hitung lintas rollover hari.
     */
    private function cumulativeDrivingMinutesToday(int $podDriverId): int
    {
        $shipments = PodShipment::query()
            ->where('pod_driver_id', $podDriverId)
            ->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_MULAI)->whereDate('recorded_at', today()))
            ->with(['tracking'])
            ->get();

        $totalMinutes = 0;

        foreach ($shipments as $shipment) {
            $mulai = $shipment->tracking->firstWhere('status', PodTracking::STATUS_MULAI);
            if ($mulai === null) {
                continue;
            }

            $selesai = $shipment->tracking->firstWhere('status', PodTracking::STATUS_SELESAI);
            $endpoint = $selesai?->recorded_at ?? now();

            $totalMinutes += $mulai->recorded_at->diffInMinutes($endpoint, absolute: true);
        }

        return $totalMinutes;
    }

    /**
     * GET /api/tms/drivers/{id}/behavior-summary — rekap kepatuhan driver
     * ini lintas SEMUA shipment-nya yang 'mulai' dalam rentang tanggal
     * (default: bulan kalender berjalan), SEKALIGUS dibandingkan dengan
     * periode SEBELUMNYA (panjang sama, langsung mendahului — lihat
     * previousPeriod()) supaya kelihatan tren membaik/memburuk, bukan cuma
     * angka mentah satu periode. CATATAN JUJUR: dihitung ULANG dari
     * pod_location_pings/pod_tracking setiap kali endpoint ini dipanggil
     * (bukan pre-agregat/tabel ringkasan terjadwal) — cukup cepat untuk
     * satu driver satu bulan (dua kali panggil sekarang, untuk periode
     * berjalan & sebelumnya), tapi kalau nanti dipakai untuk rentang
     * sangat panjang, pindahkan ke job terjadwal yang menulis tabel
     * ringkasan harian.
     */
    public function behaviorSummary(Request $request, int $id)
    {
        $driver = PodDriver::findOrFail($id);

        return response()->json([
            'syop_driver_id' => $driver->syop_driver_id,
            'nama' => $driver->nama,
            ...$this->behavior->summaryWithTrend($driver, $request),
        ]);
    }

    /**
     * GET /api/tms/behavior-summary — rekap kepatuhan LINTAS SEMUA driver
     * yang punya minimal satu shipment 'mulai' dalam rentang tanggal,
     * diurutkan dari yang paling banyak insiden (jumlah excessive_stop +
     * harsh_driving_event + insufficient_rest_shift + night_driving_shipment
     * — total_shipments/driving_minutes SENGAJA tidak ikut dihitung sebagai
     * "insiden", itu cuma volume kerja) — dipakai TMS untuk tampilan
     * "driver paling perlu perhatian" tanpa dispatcher harus tahu/menebak
     * nama driver satu-satu dulu. Sama seperti behaviorSummary() di atas,
     * dihitung ulang tiap panggil (bukan pre-agregat).
     */
    public function fleetBehaviorSummary(Request $request)
    {
        [$dateFrom, $dateTo] = $this->behavior->resolveDateRange($request);

        $driverIds = PodShipment::query()
            ->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_MULAI)->whereBetween('recorded_at', [$dateFrom, $dateTo]))
            ->whereNotNull('pod_driver_id')
            ->distinct()
            ->pluck('pod_driver_id');

        $drivers = PodDriver::query()->whereIn('id', $driverIds)->get();

        $summaries = $drivers->map(function (PodDriver $driver) use ($dateFrom, $dateTo) {
            $stats = $this->behavior->aggregateDriverBehavior($driver, $dateFrom, $dateTo);

            return [
                'id' => $driver->id,
                'syop_driver_id' => $driver->syop_driver_id,
                'nama' => $driver->nama,
                'incident_count' => $stats['excessive_stop_count']
                    + $stats['harsh_driving_event_count']
                    + $stats['insufficient_rest_shift_count']
                    + $stats['night_driving_shipment_count'],
                ...$stats,
            ];
        })->sortByDesc('incident_count')->values();

        return response()->json([
            'period' => ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()],
            'data' => $summaries,
        ]);
    }

    /**
     * GET /api/tms/trip-metrics?date_from&date_to&page&per_page — metrik per
     * trip SELESAI (sudah 'selesai' atau 'sampai_pool') yang dimulai dalam
     * rentang tanggal, bahan Penilaian Driver di TMS (BRD bab 8). Hanya
     * fakta (km, event perilaku berwaktu, kelengkapan SOP/POD, SLA) — bobot
     * & skor dihitung TMS. CATATAN: jejak GPS dihapus berkala (lihat
     * pod:prune-location-pings, 14 hari), jadi TMS harus menarik ini rutin
     * sebelum jejaknya hilang.
     */
    public function tripMetrics(Request $request)
    {
        [$dateFrom, $dateTo] = $this->behavior->resolveDateRange($request);

        $query = PodShipment::query()
            ->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_MULAI)->whereBetween('recorded_at', [$dateFrom, $dateTo]))
            ->whereHas('tracking', fn ($q) => $q->whereIn('status', [PodTracking::STATUS_SELESAI, PodTracking::STATUS_SAMPAI_POOL]))
            ->with(['driver', 'tracking', 'locationPings', 'appLifecycleEvents', 'photos', 'signature', 'pretripChecklist', 'p2hPulang'])
            ->orderBy('id');

        $page = $query->paginate(min(max($request->integer('per_page', 50), 1), 100));

        return response()->json([
            'period' => ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()],
            'data' => $page->getCollection()->map(fn (PodShipment $s) => $this->tripMetrics->forShipment($s))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * GET /api/tms/shipments — daftar SEMUA shipment lintas driver (beda
     * dari ShipmentController::index yang di-scope ke satu driver login),
     * untuk modul "Pengiriman" baru di TMS. Reuse ShipmentResource — bentuk
     * JSON PERSIS sama dengan yang dipakai app mobile driver, supaya tidak
     * ada dua definisi kontrak berbeda untuk data yang sama.
     *
     * ?status=open|selesai|mulai|tiba_terminal|mulai_loading|selesai_muat|tiba_customer|mulai_bongkar|sampai_pool (opsional, sama semantik dengan
     * ShipmentController::index — 'open' TIDAK termasuk syarat
     * is_loaded/is_delivered tambahan yang dipakai driver, karena TMS perlu
     * lihat SEMUA shipment yang belum tuntas lintas driver, termasuk yang
     * sumbernya sudah is_loaded/is_delivered tapi belum ditandai 'selesai'
     * lokal — kasus itu justru salah satu yang perlu dipantau TMS, bukan
     * disembunyikan seperti di daftar "Tugas aktif" driver).
     */
    public function shipments(Request $request)
    {
        $query = PodShipment::query()->with(['driver', 'tracking'])->orderByDesc('tanggal_loading');

        if ($request->query('status') === 'open') {
            $query->whereDoesntHave('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SELESAI));
        } elseif ($request->query('status') === 'selesai') {
            $query->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SELESAI));
        } elseif (in_array($request->query('status'), [
            PodTracking::STATUS_MULAI, PodTracking::STATUS_TIBA_TERMINAL, PodTracking::STATUS_MULAI_LOADING,
            PodTracking::STATUS_SELESAI_MUAT, PodTracking::STATUS_TIBA_CUSTOMER, PodTracking::STATUS_MULAI_BONGKAR,
            PodTracking::STATUS_SAMPAI_POOL,
        ], true)) {
            // Tahap perjalanan tertentu = status TERAKHIR shipment (sama dengan status_detail di resource).
            $query->whereRaw('(select t.status from pod_tracking t where t.pod_shipment_id = pod_shipments.id order by t.recorded_at desc, t.id desc limit 1) = ?', [$request->query('status')]);
        }

        // Pencarian No. DO/SPJ/customer — SQL LIKE di server, bukan filter di
        // klien atas satu halaman yang sudah termuat (itu cuma menyaring apa
        // yang KEBETULAN ada di halaman, bukan mencari lintas seluruh data
        // driver ini).
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_do', 'like', "%{$search}%")
                    ->orWhere('no_spj', 'like', "%{$search}%")
                    ->orWhere('customer', 'like', "%{$search}%");
            });
        }

        // Rentang tanggal muat (tanggal_loading) — YYYY-MM-DD, inklusif kedua
        // ujung. Dipakai TMS utk review harian/mingguan, sebelumnya cuma bisa
        // filter status.
        if ($dateFrom = $request->query('date_from')) {
            $query->whereDate('tanggal_loading', '>=', $dateFrom);
        }
        if ($dateTo = $request->query('date_to')) {
            $query->whereDate('tanggal_loading', '<=', $dateTo);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return ShipmentResource::collection($query->paginate($perPage));
    }

    /**
     * GET /api/tms/shipments/{id} — detail SATU shipment lintas driver
     * (BUKAN discope ke satu driver seperti ShipmentController::show),
     * termasuk foto bukti + tanda tangan + exception — modul "Pengiriman"
     * TMS butuh ini persis untuk menampilkan foto yang diunggah driver.
     */
    public function shipmentDetail(int $id)
    {
        $shipment = PodShipment::query()
            ->with(['driver', 'tracking', 'photos', 'signature', 'exception', 'locationPings', 'appLifecycleEvents', 'pretripChecklist', 'p2hPulang'])
            ->where('syop_id_dsd', $id)
            ->firstOrFail();

        return new ShipmentResource($shipment);
    }

    /**
     * GET /api/tms/shipments/{id}/audit-log — riwayat koreksi
     * catatan/realisasi_volume shipment ini (lihat
     * ShipmentController::logFieldChange di jalur driver) — sebelumnya
     * kalau driver membenarkan realisasi volume yang salah isi, TIDAK ADA
     * jejak nilai lama sama sekali.
     */
    public function shipmentAuditLog(int $id)
    {
        $shipment = PodShipment::query()
            ->with('auditLogs')
            ->where('syop_id_dsd', $id)
            ->firstOrFail();

        return response()->json([
            'data' => $shipment->auditLogs->map(fn ($log) => [
                'field' => $log->field,
                'old_value' => $log->old_value,
                'new_value' => $log->new_value,
                'recorded_at' => $log->recorded_at,
            ]),
        ]);
    }

    /**
     * GET /api/tms/photos/flagged — foto dengan lokasi_valid=false (lihat
     * ShipmentController::computeGeofence di jalur driver) dalam jendela
     * waktu terkini — sebelumnya SENYAM TOTAL, cuma terlihat kalau
     * dispatcher kebetulan buka detail shipment itu satu-satu dan lihat
     * badge-nya. Dipakai TMS CheckFlaggedPhotoAlerts (command terjadwal)
     * untuk mendorong notifikasi, sama pola dengan behavior-summary.
     *
     * Default jendela 24 jam (bukan seluruh riwayat) — endpoint ini dipoll
     * berkala, bukan sekali; parameter `since` opsional untuk kebutuhan lain.
     */
    public function flaggedPhotos(Request $request)
    {
        $since = $request->filled('since')
            ? Carbon::parse($request->query('since'))
            : now()->subDay();

        $photos = PodPhoto::query()
            ->where('lokasi_valid', false)
            ->where('taken_at', '>=', $since)
            ->with(['shipment.driver'])
            ->orderByDesc('taken_at')
            ->get();

        return response()->json([
            'data' => $photos->map(fn ($photo) => [
                'id' => $photo->id,
                'jenis_foto' => $photo->jenis_foto,
                'jarak_dari_tujuan_meter' => $photo->jarak_dari_tujuan_meter !== null
                    ? (float) $photo->jarak_dari_tujuan_meter
                    : null,
                'taken_at' => $photo->taken_at,
                'shipment' => $photo->shipment ? [
                    'id_dsd' => $photo->shipment->syop_id_dsd,
                    'no_spj' => $photo->shipment->no_spj,
                    'customer' => $photo->shipment->customer,
                ] : null,
                'driver' => $photo->shipment?->driver ? [
                    'syop_driver_id' => $photo->shipment->driver->syop_driver_id,
                    'nama' => $photo->shipment->driver->nama,
                    'no_telepon' => $photo->shipment->driver->no_telepon,
                ] : null,
            ])->values(),
        ]);
    }

    /**
     * GET /api/tms/sos-alerts — tombol darurat driver (lihat SosController &
     * migration create_pod_sos_alerts_table). Dipoll TMS tiap menit (command
     * pod:check-sos-alerts) — jendela default 15 menit (BUKAN 24 jam seperti
     * flaggedPhotos) karena SOS itu genting, alert yang lebih lama dari itu
     * hampir pasti sudah pernah kelihatan di polling sebelumnya; dedup
     * final tetap dilakukan TMS per ID (lihat NotificationService), jendela
     * ini cuma menjaga payload tidak membengkak percuma tiap polling.
     */
    public function sosAlerts(Request $request)
    {
        $since = $request->filled('since')
            ? Carbon::parse($request->query('since'))
            : now()->subMinutes(15);

        $alerts = PodSosAlert::query()
            ->where('created_at', '>=', $since)
            ->with('driver')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $alerts->map(fn (PodSosAlert $alert) => [
                'id' => $alert->id,
                'jenis' => $alert->jenis,
                'note' => $alert->note,
                'latitude' => $alert->latitude,
                'longitude' => $alert->longitude,
                'created_at' => $alert->created_at,
                'shipment' => $alert->syop_id_dsd !== null ? ['id_dsd' => $alert->syop_id_dsd] : null,
                'driver' => $alert->driver ? [
                    'syop_driver_id' => $alert->driver->syop_driver_id,
                    'nama' => $alert->driver->nama,
                    'no_telepon' => $alert->driver->no_telepon,
                ] : null,
            ])->values(),
        ]);
    }
}
