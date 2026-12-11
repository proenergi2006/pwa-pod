<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppLifecycleEventsRequest;
use App\Http\Requests\StoreExceptionRequest;
use App\Http\Requests\StoreLocationPingsRequest;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\StorePerilakuCatatanRequest;
use App\Http\Requests\StorePhotoRequest;
use App\Http\Requests\StorePretripChecklistRequest;
use App\Http\Requests\StoreRealizationRequest;
use App\Http\Requests\StoreSignatureRequest;
use App\Http\Requests\StoreTrackingRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\PodAppLifecycleEvent;
use App\Models\PodDocument;
use App\Models\PodException;
use App\Models\PodLocationPing;
use App\Models\PodPhoto;
use App\Models\PodPretripChecklist;
use App\Models\PodShipment;
use App\Models\PodShipmentAuditLog;
use App\Models\PodSignature;
use App\Models\PodTracking;
use App\Services\SyopShipmentSyncService;
use App\Services\SyopWriteBackService;
use App\Support\Geo;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Bagian 6 & 8 PRD. Sejak arsitektur pod_db terpisah diadopsi, seluruh baca/
 * tulis di controller ini beroperasi pada cache lokal (PodShipment dkk, DB
 * `ospod`) — bukan lagi langsung ke `proenergi`. Penugasan shipment disegarkan
 * dari `proenergi` (read-only) lewat SyopShipmentSyncService di awal
 * index()/show(), lihat PRD Bagian 5.2 revisi ke-2. storeTracking() jadi
 * satu pengecualian: menulis balik 2 momen selesai lewat SyopWriteBackService
 * (best-effort, lihat kelas itu) — bukan pembatalan revisi ke-2 secara umum.
 */
class ShipmentController extends Controller
{
    /**
     * Radius toleransi validasi lokasi foto (lihat computeGeofence) — 500m
     * sekadar tebakan awal (akurasi GPS smartphone di lapangan + toleransi
     * lokasi survei customer yang kadang meleset), BUKAN standar yang
     * dikonfirmasi stakeholder. Foto TETAP diterima berapa pun jaraknya —
     * ini cuma penanda, bukan validasi yang menolak upload.
     */
    private const GEOFENCE_RADIUS_METERS = 500;

    public function __construct(
        private readonly SyopShipmentSyncService $syncService,
        private readonly SyopWriteBackService $writeBackService,
    ) {}

    private function baseQuery(Request $request)
    {
        $this->syncService->syncForDriver($request->user());

        return PodShipment::query()
            ->where('pod_driver_id', $request->user()->id)
            // p2hPulang ikut dimuat agar daftar (Beranda) tahu shipment selesai yang P2H pulangnya belum diisi.
            ->with(['tracking', 'p2hPulang']);
    }

    /**
     * Semua route {id} di controller ini menerima syop_id_dsd (dipakai sebagai
     * "id_dsd" di kontrak JSON dan oleh Flutter, lihat ShipmentResource) —
     * BUKAN primary key internal pod_shipments.id. findOrFail($id) sebelumnya
     * salah mencocokkan ke primary key sehingga setiap aksi detail (show,
     * tracking, notes, photos, signature, realization, exception, pod) selalu
     * 404 untuk shipment mana pun (primary key auto-increment vs id_dsd dari
     * proenergi tidak pernah sama).
     */
    private function findShipment(Request $request, int $id)
    {
        return $this->baseQuery($request)->where('syop_id_dsd', $id)->firstOrFail();
    }

    /**
     * FR-7.7 (revisi): tanda tangan & realisasi volume adalah bukti serah
     * terima customer — hanya boleh diisi setelah driver tiba di lokasi
     * bongkar (tiba_customer), bukan di fase muat. Menjaga integritas data
     * di level backend, tidak hanya UI.
     */
    private function ensureReachedBongkar(PodShipment $shipment): void
    {
        $reached = $shipment->tracking->contains(
            fn (PodTracking $t) => in_array($t->status, [PodTracking::STATUS_TIBA_CUSTOMER, PodTracking::STATUS_MULAI_BONGKAR, PodTracking::STATUS_SELESAI], true)
        );

        if (! $reached) {
            throw ValidationException::withMessages([
                'status' => ['Hanya bisa diisi setelah driver sampai di lokasi bongkar.'],
            ]);
        }
    }

    /**
     * Batas per_page dipatok (bukan bebas dari client) supaya driver dengan
     * riwayat sangat panjang (413 shipment untuk BAMBANG saja) tidak bisa
     * memaksa satu query mengembalikan ribuan baris sekaligus.
     */
    private function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 20), 1), 50);
    }

    /**
     * GET /api/shipments?status=open — dulu ->get() memuat SELURUH shipment
     * driver lalu memfilter "open" di memori PHP; untuk driver dengan
     * ratusan shipment ini berarti satu response JSON raksasa di setiap buka
     * Home. Filter "open" sekarang didorong ke SQL (whereDoesntHave) dan
     * hasilnya dipaginasi — 'selesai' adalah status terminal (tidak pernah
     * diikuti status lain), jadi "belum pernah tercatat 'selesai'" ekuivalen
     * dengan "status terakhir bukan selesai".
     *
     * Regresi: filter di atas SAJA salah hitung — driver yang login lama
     * bisa punya ratusan shipment lama (mis. 2023) yang sudah lama selesai
     * lewat cara lain SEBELUM OSPOD ada, tapi tidak pernah dapat baris
     * pod_tracking 'selesai' LOKAL (wajar, OSPOD belum ada waktu itu), jadi
     * tetap terhitung "open" selamanya. Ditambah syarat dari SUMBER
     * (is_loaded/is_delivered/is_cancel di-cache dari proenergi.pro_po_ds_detail
     * tiap sync, lihat SyopShipmentSyncService) — jauh lebih otoritatif
     * karena tidak bergantung riwayat lokal OSPOD sama sekali.
     *
     * PENTING: syarat is_loaded/is_delivered=false HANYA berlaku untuk
     * shipment yang BELUM PERNAH disentuh driver lewat OSPOD (belum ada
     * baris pod_tracking sama sekali) — begitu driver mulai (ada minimal 1
     * baris tracking), shipment tetap dianggap aktif SAMPAI 'selesai' lokal,
     * walau is_loaded ikut jadi true di tengah jalan (ditulis balik sendiri
     * oleh OSPOD saat 'selesai_muat', lihat SyopWriteBackService). Tanpa
     * pengecualian ini, shipment yang sedang dalam perjalanan ke customer
     * akan hilang dari SATU-SATUNYA daftar yang dipakai driver utk
     * melanjutkan shipment itu, begitu etape muat selesai.
     */
    public function index(Request $request)
    {
        $query = $this->baseQuery($request)->orderByDesc('tanggal_loading');

        if ($request->query('status') === 'open') {
            // Trip yang dibatalkan di SYOP tidak pernah tampil sebagai tugas aktif, walau driver sudah sempat memulai.
            $query->where('is_cancel', false)
                ->whereDoesntHave('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SELESAI))
                ->where(function ($q) {
                    $q->whereHas('tracking')
                        ->orWhere(function ($q2) {
                            $q2->where('is_loaded', false)
                                ->where('is_delivered', false)
                                ->when(config('pod.tasks_since'), fn ($q3, $since) => $q3->whereDate('tanggal_loading', '>=', $since));
                        });
                });
        }

        return ShipmentResource::collection($query->paginate($this->perPage($request)));
    }

    /** GET /api/shipments/history — lihat catatan pagination di index(). */
    public function history(Request $request)
    {
        $query = $this->baseQuery($request)
            ->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SELESAI))
            ->orderByDesc('tanggal_loading');

        return ShipmentResource::collection($query->paginate($this->perPage($request)));
    }

    /** GET /api/shipments/{id} */
    public function show(Request $request, int $id)
    {
        $shipment = $this->baseQuery($request)
            ->with(['photos', 'signature', 'exception', 'locationPings', 'appLifecycleEvents', 'pretripChecklist', 'p2hPulang'])
            ->where('syop_id_dsd', $id)
            ->firstOrFail();

        return new ShipmentResource($shipment);
    }

    /**
     * POST /api/shipments/{id}/tracking — FR-2.3, FR-4.2, FR-9.2, FR-10.2, FR-11.2
     *
     * selesai_muat/selesai memicu tulis balik best-effort ke proenergi
     * (SyopWriteBackService) SETELAH pod_tracking lokal berhasil tersimpan —
     * urutan ini disengaja: keberhasilan alur driver di OSPOD tidak pernah
     * digantungkan ke keberhasilan tulis balik itu.
     */
    public function storeTracking(StoreTrackingRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        $this->ensureMandatoryEvidence($shipment, (string) $request->string('status'));

        $tracking = PodTracking::create([
            'pod_shipment_id' => $shipment->id,
            'status' => $request->string('status'),
            'latitude' => $request->float('latitude'),
            'longitude' => $request->float('longitude'),
            'accuracy_m' => $request->input('accuracy_m'),
            'recorded_at' => now(),
            'created_by' => $request->user()->nama,
        ]);

        // (string) wajib di sini — $tracking->status berasal dari
        // $request->string(...) (Illuminate\Support\Stringable), BUKAN
        // string biasa; tanpa cast ini, === terhadap konstanta PodTracking
        // selalu false (object vs string) dan tulis balik tidak PERNAH
        // terpicu sama sekali, diam-diam.
        $status = (string) $tracking->status;
        if ($status === PodTracking::STATUS_SELESAI_MUAT) {
            $this->writeBackService->markLoaded($shipment, $tracking->recorded_at);
        } elseif ($status === PodTracking::STATUS_SELESAI) {
            $this->writeBackService->markDelivered($shipment, $tracking->recorded_at);
        }

        return response()->json(['tracking' => $tracking], 201);
    }

    /**
     * Bukti WAJIB per tahap (revisi alur). Hanya ditegakkan bila config('pod.enforce_evidence') true —
     * default mati agar klien lama tidak macet. Lihat config/pod.php.
     *  - 'mulai'        : P2H berangkat lengkap (3 centang) + foto selfie_berangkat
     *  - 'selesai_muat' : foto surat_jalan (dokumen) + segel + sampel
     *  - 'selesai'      : foto bongkaran + tanda tangan + realisasi volume
     *  - 'sampai_pool'  : P2H pulang + foto selfie_pulang
     */
    private function ensureMandatoryEvidence(PodShipment $shipment, string $status): void
    {
        if (! config('pod.enforce_evidence')) {
            return;
        }

        $missing = [];

        if ($status === PodTracking::STATUS_MULAI) {
            $p2h = $shipment->pretripChecklist()->first();
            if (! $p2h || ! $p2h->dokumen_lengkap || ! $p2h->segel_sesuai || ! $p2h->kendaraan_siap) {
                $missing[] = 'P2H berangkat (dokumen lengkap, segel sesuai, kendaraan siap) belum lengkap';
            }
            if (! $shipment->photos()->where('jenis_foto', PodPhoto::JENIS_SELFIE_BERANGKAT)->exists()) {
                $missing[] = 'foto selfie P2H berangkat belum ada';
            }
        }

        if ($status === PodTracking::STATUS_SAMPAI_POOL) {
            if (! $shipment->p2hPulang()->exists()) {
                $missing[] = 'P2H pulang belum diisi';
            }
            if (! $shipment->photos()->where('jenis_foto', PodPhoto::JENIS_SELFIE_PULANG)->exists()) {
                $missing[] = 'foto selfie P2H pulang belum ada';
            }
        }

        if ($status === PodTracking::STATUS_SELESAI) {
            if (! $shipment->photos()->where('jenis_foto', PodPhoto::JENIS_BONGKARAN)->exists()) {
                $missing[] = 'foto bongkaran belum ada';
            }
            if (! $shipment->signature()->exists()) {
                $missing[] = 'tanda tangan penerima belum ada';
            }
            if ($shipment->realisasi_volume === null) {
                $missing[] = 'realisasi volume belum diisi';
            }
        }

        if ($status === PodTracking::STATUS_SELESAI_MUAT) {
            foreach ([
                PodPhoto::JENIS_SURAT_JALAN => 'foto dokumen (surat jalan)',
                PodPhoto::JENIS_SEGEL => 'foto segel',
                PodPhoto::JENIS_SAMPEL => 'foto sampel',
            ] as $jenis => $label) {
                if (! $shipment->photos()->where('jenis_foto', $jenis)->exists()) {
                    $missing[] = "{$label} belum ada";
                }
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'status' => ['Bukti wajib belum lengkap: '.implode('; ', $missing).'.'],
            ]);
        }
    }

    /**
     * POST /api/shipments/{id}/location-pings — jejak GPS berkelanjutan
     * (BUKAN milestone), dikirim sebagai batch supaya tidak satu request per
     * titik. Mobile hanya merekam saat layar shipment aktif (foreground) —
     * lihat catatan di migration create_pod_location_pings_table.
     */
    public function storeLocationPings(StoreLocationPingsRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        // Model::insert() adalah passthrough langsung ke query builder —
        // BYPASS cast Eloquent, jadi recorded_at (ISO 8601 dengan offset
        // timezone dari mobile, mis. "2026-09-09T13:49:24+07:00") harus
        // di-parse manual ke Carbon dulu sebelum masuk SQL, kalau tidak
        // MySQL menolak formatnya (SQLSTATE 22007 Invalid datetime format).
        $rows = collect($request->input('points'))->map(fn (array $point) => [
            'pod_shipment_id' => $shipment->id,
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'accuracy_m' => $point['accuracy_m'] ?? null,
            'speed_kmh' => $point['speed_kmh'] ?? null,
            'recorded_at' => Carbon::parse($point['recorded_at']),
        ])->all();

        PodLocationPing::insert($rows);

        return response()->json(['stored' => count($rows)], 201);
    }

    /**
     * POST /api/shipments/{id}/lifecycle-events — event resumed/paused app
     * (WidgetsBindingObserver di mobile), dikirim batch sama seperti
     * storeLocationPings(). Dipakai TmsController::detectExcessiveStops
     * untuk menandai titik henti yang kemungkinan besar karena app ditutup,
     * bukan truk benar-benar diam.
     */
    public function storeLifecycleEvents(StoreAppLifecycleEventsRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        $rows = collect($request->input('events'))->map(fn (array $event) => [
            'pod_shipment_id' => $shipment->id,
            'event' => $event['event'],
            'recorded_at' => Carbon::parse($event['recorded_at']),
        ])->all();

        PodAppLifecycleEvent::insert($rows);

        return response()->json(['stored' => count($rows)], 201);
    }

    /** POST /api/shipments/{id}/notes — FR-8.1–8.5 */
    public function storeNote(StoreNoteRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);
        $before = $shipment->catatan;

        $shipment->update(['catatan' => $request->input('catatan')]);

        $this->logFieldChange($shipment, 'catatan', $before, $shipment->catatan);

        return response()->json(['catatan' => $shipment->catatan]);
    }

    /**
     * POST /api/shipments/{id}/perilaku-catatan — konteks driver atas
     * insiden perilaku (lihat migration add_perilaku_catatan_to_pod_shipments_table).
     * Terpisah dari storeNote() di atas (catatan pengiriman umum) SENGAJA —
     * tujuannya beda, dan supaya mobile app bisa menampilkan/mengedit
     * keduanya independen tanpa saling menimpa.
     */
    public function storePerilakuCatatan(StorePerilakuCatatanRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);
        $before = $shipment->perilaku_catatan;
        $catatan = $request->input('catatan');

        $shipment->update([
            'perilaku_catatan' => $catatan,
            'perilaku_catatan_at' => $catatan !== null && $catatan !== '' ? now() : null,
        ]);

        $this->logFieldChange($shipment, 'perilaku_catatan', $before, $shipment->perilaku_catatan);

        return response()->json([
            'perilaku_catatan' => $shipment->perilaku_catatan,
            'perilaku_catatan_at' => $shipment->perilaku_catatan_at,
        ]);
    }

    /** POST /api/shipments/{id}/photos — FR-6.1–6.6 */
    public function storePhoto(StorePhotoRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        $path = $request->file('photo')->store("pod_photos/{$shipment->id}", 'public');
        $jenisFoto = $request->string('jenis_foto')->value();
        $latitude = $request->input('latitude');
        $longitude = $request->input('longitude');

        [$jarakDariTujuanMeter, $lokasiValid] = $this->computeGeofence($shipment, $jenisFoto, $latitude, $longitude);

        $photo = PodPhoto::create([
            'pod_shipment_id' => $shipment->id,
            'jenis_foto' => $jenisFoto,
            'file_path' => $path,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'taken_at' => now(),
            'jarak_dari_tujuan_meter' => $jarakDariTujuanMeter,
            'lokasi_valid' => $lokasiValid,
        ]);

        return response()->json(['photo' => $photo], 201);
    }

    /**
     * Validasi KASAR "foto diambil di lokasi yang benar" — jarak garis lurus
     * dari GPS foto ke lokasi tujuan yang relevan. 'surat_jalan' selalu
     * diambil di etape muat (lihat mobile shipment_arrival_screen.dart:
     * `isMuatLeg ? 'surat_jalan' : 'kendaraan_tiba'`), jenis lainnya
     * (kendaraan_tiba/meter_akhir/bongkaran) selalu di etape bongkar.
     * Null kalau GPS foto atau koordinat tujuan tidak diketahui — TIDAK
     * mengarang "valid" dari data kosong.
     *
     * @return array{0: ?float, 1: ?bool}
     */
    private function computeGeofence(PodShipment $shipment, string $jenisFoto, mixed $latitude, mixed $longitude): array
    {
        if ($latitude === null || $longitude === null) {
            return [null, null];
        }

        if ($jenisFoto === PodPhoto::JENIS_SURAT_JALAN) {
            $targetLat = $shipment->terminal_lat;
            $targetLng = $shipment->terminal_lng;
        } else {
            $targetLat = $shipment->customer_lat
                ?? $shipment->tracking->firstWhere('status', PodTracking::STATUS_TIBA_CUSTOMER)?->latitude;
            $targetLng = $shipment->customer_lng
                ?? $shipment->tracking->firstWhere('status', PodTracking::STATUS_TIBA_CUSTOMER)?->longitude;
        }

        if ($targetLat === null || $targetLng === null) {
            return [null, null];
        }

        $jarakMeter = Geo::haversineMeters((float) $latitude, (float) $longitude, (float) $targetLat, (float) $targetLng);

        return [round($jarakMeter, 1), $jarakMeter <= self::GEOFENCE_RADIUS_METERS];
    }

    /** DELETE /api/shipments/{id}/photos/{photoId} — FR-6.4 */
    public function destroyPhoto(Request $request, int $id, int $photoId)
    {
        $shipment = $this->findShipment($request, $id);
        $photo = PodPhoto::where('pod_shipment_id', $shipment->id)->findOrFail($photoId);

        Storage::disk('public')->delete($photo->file_path);
        $photo->delete();

        return response()->json(null, 204);
    }

    /** POST /api/shipments/{id}/signature — FR-7.1–7.7 (hanya fase bongkar) */
    public function storeSignature(StoreSignatureRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);
        $this->ensureReachedBongkar($shipment);

        $path = $request->file('signature')->store("pod_signatures/{$shipment->id}", 'public');
        $previous = PodSignature::where('pod_shipment_id', $shipment->id)->first();

        $signature = PodSignature::updateOrCreate(
            ['pod_shipment_id' => $shipment->id],
            [
                'nama_penerima' => $request->string('nama_penerima'),
                'jabatan_penerima' => $request->string('jabatan_penerima')->value() ?: null,
                'file_path' => $path,
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'signed_at' => now(),
            ]
        );

        // Revisi tanda tangan (mis. salah/tidak jelas): berkas lama dihapus agar tidak jadi sisa di penyimpanan,
        // dan pergantiannya dicatat di audit log shipment.
        if ($previous && $previous->file_path !== $path) {
            Storage::disk('public')->delete($previous->file_path);
            $this->logFieldChange(
                $shipment,
                'tanda_tangan',
                "{$previous->nama_penerima} @ {$previous->signed_at}",
                "{$signature->nama_penerima} @ {$signature->signed_at} (direvisi)",
            );
        }

        return response()->json(['signature' => $signature], 201);
    }

    /**
     * POST /api/shipments/{id}/realization — realisasi volume bongkar (Liter)
     * diisi customer saat bongkaran selesai. Diminta eksplisit oleh
     * stakeholder, di luar cakupan PRD Bagian 6 asli.
     */
    public function storeRealization(StoreRealizationRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);
        $this->ensureReachedBongkar($shipment);
        $beforeVolume = $shipment->realisasi_volume === null ? null : (float) $shipment->realisasi_volume;
        $beforeSuhu = $shipment->realisasi_suhu_celsius === null ? null : (float) $shipment->realisasi_suhu_celsius;

        $shipment->update([
            'realisasi_volume' => $request->float('realisasi_volume'),
            // Suhu MENTAH, opsional — lihat migration
            // add_realisasi_suhu_to_pod_shipments_table untuk alasan kenapa
            // tidak ada koreksi/konversi di sini.
            'realisasi_suhu_celsius' => $request->has('suhu_celsius') ? $request->float('suhu_celsius') : $shipment->realisasi_suhu_celsius,
            'tgl_realisasi' => now(),
        ]);

        $this->logFieldChange($shipment, 'realisasi_volume', $beforeVolume, (float) $shipment->realisasi_volume);
        if ($request->has('suhu_celsius')) {
            $this->logFieldChange($shipment, 'realisasi_suhu_celsius', $beforeSuhu, (float) $shipment->realisasi_suhu_celsius);
        }

        return response()->json([
            'realisasi_volume_liter' => (float) $shipment->realisasi_volume,
            'realisasi_suhu_celsius' => $shipment->realisasi_suhu_celsius !== null ? (float) $shipment->realisasi_suhu_celsius : null,
            'tgl_realisasi' => $shipment->tgl_realisasi,
        ]);
    }

    /**
     * Dicatat hanya kalau nilainya BENAR-BENAR berubah (bukan tiap kali
     * endpoint dipanggil) — pengisian PERTAMA KALI dari nilai kosong tetap
     * tercatat (transisi null->isi juga bagian dari riwayat), yang
     * dilewati cuma submit ulang dengan nilai identik (mis. retry jaringan
     * dari mobile, idempoten seperti pola lain di controller ini).
     */
    private function logFieldChange(PodShipment $shipment, string $field, mixed $oldValue, mixed $newValue): void
    {
        if ($oldValue === $newValue) {
            return;
        }

        PodShipmentAuditLog::create([
            'pod_shipment_id' => $shipment->id,
            'field' => $field,
            'old_value' => $oldValue === null ? null : (string) $oldValue,
            'new_value' => $newValue === null ? null : (string) $newValue,
        ]);
    }

    /**
     * POST /api/shipments/{id}/pretrip-checklist — Pemeriksaan awal (layar
     * 03/DETAIL PENGIRIMAN: dokumen lengkap/segel tangki sesuai/kendaraan
     * siap), sebelumnya murni state lokal di HP driver yang TIDAK PERNAH
     * terekam ke server — cuma syarat tombol "Mulai perjalanan" aktif lalu
     * hilang begitu saja. updateOrCreate (bukan create) — idempoten kalau
     * mobile retry setelah gangguan jaringan, TIDAK menegakkan bahwa ketiga
     * nilainya harus true (backend cuma merekam apa yang dikirim; gerbang
     * "harus lengkap semua" tetap urusan UI mobile, sama seperti pola
     * exception/realisasi lain di controller ini).
     */
    public function storePretripChecklist(StorePretripChecklistRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        // Ada butir 'x' (tidak baik) → kendaraan tidak boleh dinyatakan siap, apa pun yang dikirim klien.
        $kendaraanSiap = $request->boolean('kendaraan_siap');
        foreach ((array) $request->input('detail.items', []) as $it) {
            if (($it['s'] ?? null) === 'x') {
                $kendaraanSiap = false;
            }
        }

        // Satu baris per (shipment, jenis): 'berangkat' (default, klien lama) atau 'pulang'.
        $checklist = PodPretripChecklist::updateOrCreate(
            ['pod_shipment_id' => $shipment->id, 'jenis' => $request->input('jenis', PodPretripChecklist::JENIS_BERANGKAT)],
            [
                'dokumen_lengkap' => $request->boolean('dokumen_lengkap'),
                'segel_sesuai' => $request->boolean('segel_sesuai'),
                'kendaraan_siap' => $kendaraanSiap,
                'recorded_at' => now(),
                // Hanya diubah bila dikirim, agar klien lama tidak menghapus detail yang sudah ada.
                ...$request->only(['tipe_template', 'odometer', 'detail']),
            ]
        );

        return response()->json(['pretrip_checklist' => $checklist], 201);
    }

    /**
     * POST /api/shipments/{id}/exception — fitur baru ditemukan di database
     * operasional (pro_pod_exception), belum ada di alur PRD asli. Lihat PRD
     * Bagian 10.
     */
    public function storeException(StoreExceptionRequest $request, int $id)
    {
        $shipment = $this->findShipment($request, $id);

        $exception = PodException::updateOrCreate(
            ['pod_shipment_id' => $shipment->id],
            [
                'jenis' => $request->string('jenis'),
                'catatan' => $request->string('catatan'),
                'volume_realisasi' => $request->input('volume_realisasi'),
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'reported_at' => now(),
            ]
        );

        return response()->json(['exception' => $exception], 201);
    }

    /**
     * GET /api/shipments/{id}/pod — FR-14.2/14.3. Digenerate ulang setiap
     * dipanggil (murah untuk ukuran dokumen ini) dan disimpan ke Storage +
     * dicatat di tabel pod_documents untuk audit. Dibuka lewat browser
     * eksternal via url_launcher, karenanya endpoint ini juga menerima token
     * lewat query string (lihat TokenFromQueryString).
     */
    public function pod(Request $request, int $id)
    {
        $shipment = $this->baseQuery($request)
            ->with(['photos', 'signature'])
            ->where('syop_id_dsd', $id)
            ->firstOrFail();

        if ($shipment->tracking->last()?->status !== PodTracking::STATUS_SELESAI) {
            abort(422, 'Dokumen POD hanya tersedia setelah shipment selesai (Selesai Bongkar).');
        }

        $pdf = Pdf::loadView('pod.document', [
            'shipment' => $shipment,
            'noSpj' => $shipment->no_spj,
            'terminal' => (object) [
                'nama_terminal' => $shipment->terminal_nama,
                'alamat_terminal' => $shipment->terminal_alamat,
            ],
            'driver' => $shipment->driver,
            'vehicle' => (object) ['plat_mobil' => $shipment->kendaraan_plat],
            'tracking' => $shipment->tracking,
            'milestones' => [
                PodTracking::STATUS_MULAI => 'Mulai',
                PodTracking::STATUS_TIBA_TERMINAL => 'Sampai Lokasi Muat',
                PodTracking::STATUS_SELESAI_MUAT => 'Selesai Muat',
                PodTracking::STATUS_TIBA_CUSTOMER => 'Sampai Lokasi Bongkar',
                PodTracking::STATUS_SELESAI => 'Selesai Bongkar',
            ],
            'fotoMuat' => $shipment->photos->where('jenis_foto', PodPhoto::JENIS_SURAT_JALAN),
            'fotoBongkar' => $shipment->photos->where('jenis_foto', PodPhoto::JENIS_BONGKARAN),
        ])->setPaper('a4');

        $filename = 'POD-'.str_replace(['/', ' '], '-', $shipment->no_spj ?: (string) $shipment->syop_id_dsd).'.pdf';
        $storagePath = "pod_documents/{$shipment->id}/{$filename}";
        Storage::disk('public')->put($storagePath, $pdf->output());

        PodDocument::updateOrCreate(
            ['pod_shipment_id' => $shipment->id],
            [
                'no_spj' => $shipment->no_spj,
                'pdf_url' => Storage::disk('public')->url($storagePath),
                'generated_at' => now(),
            ]
        );

        return $pdf->stream($filename);
    }

    /**
     * GET /api/shipments/{id}/surat-jalan — dokumen Surat Jalan (PDF)
     * ditampilkan di layar 03/DETAIL PENGIRIMAN, SEBELUM shipment dimulai —
     * beda dari pod() di atas (yang cuma tersedia SETELAH selesai bongkar
     * dan berisi ringkasan bukti serah terima). Seluruh data yang dipakai
     * (no_spj, kendaraan, terminal, dst.) sudah tercache di pod_shipments
     * sejak sync (lihat SyopShipmentSyncService) — TIDAK ADA tabel/file
     * surat jalan terpisah di proenergi, jadi dokumen ini digenerate dari
     * data assignment yang sama, bukan disalin dari sistem lain.
     *
     * Tidak digating status (tersedia sejak shipment ditugaskan) dan TIDAK
     * dicatat ke pod_documents (tabel itu khusus dokumen POD pasca-bongkar,
     * lihat pod() — surat jalan bukan bukti serah terima, tidak perlu audit
     * trail yang sama).
     */
    public function suratJalan(Request $request, int $id)
    {
        $shipment = $this->baseQuery($request)
            ->where('syop_id_dsd', $id)
            ->firstOrFail();

        $pdf = Pdf::loadView('pod.surat_jalan', [
            'shipment' => $shipment,
            'noSpj' => $shipment->no_spj,
            'driver' => $shipment->driver,
            'vehicle' => (object) ['plat_mobil' => $shipment->kendaraan_plat],
            'terminal' => (object) [
                'nama_terminal' => $shipment->terminal_nama,
                'alamat_terminal' => $shipment->terminal_alamat,
            ],
        ])->setPaper('a4');

        $filename = 'SJ-'.str_replace(['/', ' '], '-', $shipment->no_spj ?: (string) $shipment->syop_id_dsd).'.pdf';

        return $pdf->stream($filename);
    }
}
