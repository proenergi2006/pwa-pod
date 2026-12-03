<?php

namespace App\Services;

use App\Models\PodAppLifecycleEvent;
use App\Models\PodDriver;
use App\Models\PodLocationPing;
use App\Models\PodShipment;
use App\Models\PodTracking;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Deteksi & rekap perilaku mengemudi (istirahat, rem/gas mendadak, ngebut,
 * berhenti berlebihan, mengemudi jam rawan kantuk) — diekstrak dari
 * TmsController supaya bisa dipakai ulang oleh DriverBehaviorController
 * (endpoint driver-facing "statistik saya", auth Sanctum) TANPA menduplikasi
 * logika deteksi yang sama persis dengan yang dipakai TMS (behaviorSummary/
 * fleetBehaviorSummary/fleetPositions, semua API-key TMS). SATU-SATUNYA
 * sumber kebenaran untuk seluruh ambang batas & heuristik ini — lihat
 * masing-masing konstanta untuk catatan jujur soal validitasnya.
 */
class DriverBehaviorService
{
    /** Ambang pelanggaran kecepatan — satu angka global untuk semua rute/cabang (belum dibedakan per zona/jalan). */
    public const SPEED_LIMIT_KMH = 80;

    /**
     * Dua titik GPS berurutan dianggap "di tempat yang sama" kalau jaraknya
     * di bawah radius ini — dipakai deteksi berhenti berlebihan. Perlu
     * cukup lebar untuk menyerap noise GPS biasa (beberapa puluh meter),
     * tapi cukup sempit supaya truk yang benar-benar jalan pelan tidak
     * ikut ke-flag sebagai "berhenti".
     */
    public const STOP_RADIUS_METERS = 150;

    /**
     * Deteksi berhenti berlebihan: kalau jeda dua titik yang berdekatan
     * (lihat STOP_RADIUS_METERS) lebih lama dari ini, dianggap "titik henti".
     */
    public const EXCESSIVE_STOP_MINUTES = 30;

    /**
     * Deteksi durasi mengemudi berlebihan (risiko kelelahan) — 4 jam merujuk
     * PP 74/2014 ttg Angkutan Jalan (batas mengemudi terus-menerus sebelum
     * wajib istirahat), BUKAN keputusan bisnis yang sudah dikonfirmasi ke
     * stakeholder, jadi anggap ini asumsi awal yang bisa direvisi.
     */
    public const MAX_CONTINUOUS_DRIVING_HOURS = 4;

    /**
     * Deteksi kelelahan LINTAS shipment dalam satu hari kalender. 8 jam
     * merujuk jam kerja standar (UU Ketenagakerjaan), BUKAN keputusan
     * bisnis yang sudah dikonfirmasi ke stakeholder.
     */
    public const MAX_DAILY_DRIVING_HOURS = 8;

    /**
     * Rem/gas mendadak: dua titik GPS BERURUTAN (bukan lintas seluruh
     * jejak) dianggap satu "kejadian" kalau selisih kecepatannya melewati
     * ambang ini DALAM jendela waktu HARSH_EVENT_MAX_GAP_SECONDS. Angka 20
     * km/h adalah tebakan awal yang belum divalidasi ke data lapangan
     * sungguhan, BUKAN standar industri yang dikonfirmasi.
     */
    public const HARSH_EVENT_MIN_SPEED_DELTA_KMH = 20;

    /**
     * Jejak GPS berbasis event/jarak (distanceFilter 50m di mobile, BUKAN
     * interval waktu tetap), jadi jeda antar titik SANGAT bervariasi.
     * Event HANYA dihitung kalau jeda dua titik itu SENDIRI cukup singkat
     * (di bawah ambang ini) — kalau jaraknya lebih dari itu, dilewati sama
     * sekali (tidak dihitung aman ATAUPUN keras, datanya memang tidak
     * cukup rapat untuk disimpulkan). Menghindari false positive, bukan
     * supaya tidak pernah melewatkan kejadian asli.
     */
    public const HARSH_EVENT_MAX_GAP_SECONDS = 8;

    /**
     * Jeda istirahat minimum ANTAR shift. 8 jam sekadar tebakan awal
     * (referensi longgar ke pola istirahat kerja umum), BUKAN keputusan
     * bisnis yang sudah dikonfirmasi stakeholder.
     */
    public const MIN_REST_HOURS_BETWEEN_SHIFTS = 8;

    /**
     * Jam rawan kantuk (00:00–04:00 waktu APP_TIMEZONE, lihat config
     * app.timezone) — dipilih dari intuisi umum "jam kosong lalu lintas
     * paling gelap", BUKAN riset kecelakaan lalu lintas yang divalidasi
     * untuk konteks Indonesia/trayek perusahaan ini.
     */
    public const NIGHT_DRIVING_START_HOUR = 0;

    public const NIGHT_DRIVING_END_HOUR = 4;

    /**
     * Jeda antara $referenceTime dan waktu 'selesai' shipment TERAKHIR
     * driver ini yang tercatat SEBELUM $referenceTime (mengecualikan
     * $excludeShipmentId, biasanya shipment yang sedang dinilai sendiri).
     * Null kalau tidak ada shipment selesai sebelumnya sama sekali —
     * SENGAJA tidak dianggap "istirahat cukup" ataupun "kurang", cuma
     * berarti datanya tidak cukup untuk disimpulkan (mis. shipment pertama
     * driver ini di sistem).
     */
    public function hoursSinceLastCompletedShift(int $podDriverId, ?int $excludeShipmentId, Carbon $referenceTime): ?float
    {
        $lastSelesai = PodTracking::query()
            ->where('status', PodTracking::STATUS_SELESAI)
            ->where('recorded_at', '<', $referenceTime)
            ->whereHas('shipment', function ($q) use ($podDriverId, $excludeShipmentId) {
                $q->where('pod_driver_id', $podDriverId);
                if ($excludeShipmentId !== null) {
                    $q->where('id', '!=', $excludeShipmentId);
                }
            })
            ->orderByDesc('recorded_at')
            ->first();

        if ($lastSelesai === null) {
            return null;
        }

        return round($referenceTime->diffInMinutes($lastSelesai->recorded_at, absolute: true) / 60, 1);
    }

    /** Lihat NIGHT_DRIVING_START_HOUR/END_HOUR — hour() memakai zona waktu app (Asia/Jakarta), lihat config('app.timezone'). */
    public function isNightDriving(Carbon $at): bool
    {
        return $at->hour >= self::NIGHT_DRIVING_START_HOUR && $at->hour < self::NIGHT_DRIVING_END_HOUR;
    }

    /**
     * Rem/gas mendadak antar titik GPS BERURUTAN — lihat catatan panjang di
     * HARSH_EVENT_MAX_GAP_SECONDS soal kenapa jeda dua titik dibatasi
     * (menghindari false positive dari sampling jarang), bukan dihitung
     * lintas seluruh jejak seperti detectExcessiveStops.
     *
     * @param  Collection<int, PodLocationPing>  $pings  urutan ASCENDING recorded_at.
     * @return array<int, array{type: string, latitude: string, longitude: string, recorded_at: Carbon, delta_speed_kmh: float, gap_seconds: int}>
     */
    public function detectHarshDrivingEvents($pings): array
    {
        $events = [];
        $pings = $pings->values();

        for ($i = 1; $i < $pings->count(); $i++) {
            $prev = $pings[$i - 1];
            $curr = $pings[$i];

            if ($prev->speed_kmh === null || $curr->speed_kmh === null) {
                continue;
            }

            $gapSeconds = $prev->recorded_at->diffInSeconds($curr->recorded_at);

            if ($gapSeconds > self::HARSH_EVENT_MAX_GAP_SECONDS) {
                continue;
            }

            $deltaSpeed = (float) $curr->speed_kmh - (float) $prev->speed_kmh;

            if (abs($deltaSpeed) < self::HARSH_EVENT_MIN_SPEED_DELTA_KMH) {
                continue;
            }

            $events[] = [
                'type' => $deltaSpeed < 0 ? 'pengereman' : 'akselerasi',
                'latitude' => $curr->latitude,
                'longitude' => $curr->longitude,
                'recorded_at' => $curr->recorded_at,
                'delta_speed_kmh' => round(abs($deltaSpeed), 1),
                'gap_seconds' => $gapSeconds,
            ];
        }

        return $events;
    }

    /**
     * Jumlah "episode" ngebut — titik-titik is_speeding BERURUTAN
     * digabung jadi satu episode (bukan dihitung per-titik, yang cuma akan
     * mencerminkan frekuensi sampling GPS, bukan jumlah kejadian
     * sungguhan) — dipakai aggregateDriverBehavior().
     *
     * @param  Collection<int, PodLocationPing>  $pings
     */
    public function countSpeedingEpisodes($pings): int
    {
        $episodes = 0;
        $inEpisode = false;

        foreach ($pings->values() as $ping) {
            $isSpeeding = $ping->speed_kmh !== null && (float) $ping->speed_kmh > self::SPEED_LIMIT_KMH;

            if ($isSpeeding && ! $inEpisode) {
                $episodes++;
            }

            $inEpisode = $isSpeeding;
        }

        return $episodes;
    }

    /**
     * Episode ngebut BERRINCI (waktu mulai/selesai, kecepatan maksimum, titik
     * puncak) — versi detail countSpeedingEpisodes(), dipakai Penilaian
     * Driver di TMS (setiap episode jadi satu event yang bisa direview).
     * Definisi episode SAMA persis dengan countSpeedingEpisodes (titik
     * is_speeding berurutan = satu episode), jadi jumlahnya selalu cocok.
     *
     * @param  Collection<int, PodLocationPing>  $pings  urutan ASCENDING recorded_at.
     * @return array<int, array{started_at: Carbon, ended_at: Carbon, max_speed_kmh: float, latitude: string, longitude: string}>
     */
    public function speedingEpisodes($pings): array
    {
        $episodes = [];
        $current = null;

        foreach ($pings->values() as $ping) {
            $isSpeeding = $ping->speed_kmh !== null && (float) $ping->speed_kmh > self::SPEED_LIMIT_KMH;

            if (! $isSpeeding) {
                if ($current !== null) {
                    $episodes[] = $current;
                    $current = null;
                }

                continue;
            }

            $speed = (float) $ping->speed_kmh;
            if ($current === null) {
                $current = [
                    'started_at' => $ping->recorded_at,
                    'ended_at' => $ping->recorded_at,
                    'max_speed_kmh' => $speed,
                    'latitude' => $ping->latitude,
                    'longitude' => $ping->longitude,
                ];

                continue;
            }

            $current['ended_at'] = $ping->recorded_at;
            if ($speed > $current['max_speed_kmh']) {
                $current['max_speed_kmh'] = $speed;
                $current['latitude'] = $ping->latitude;
                $current['longitude'] = $ping->longitude;
            }
        }

        if ($current !== null) {
            $episodes[] = $current;
        }

        return $episodes;
    }

    /**
     * @param  Collection<int, PodLocationPing>  $pings
     * @param  Collection<int, PodAppLifecycleEvent>  $lifecycleEvents
     * @return array<int, array{latitude: string, longitude: string, started_at: Carbon, ended_at: Carbon, duration_minutes: int, likely_app_backgrounded: bool}>
     */
    public function detectExcessiveStops($pings, $lifecycleEvents): array
    {
        $stops = [];
        $pings = $pings->values();

        for ($i = 1; $i < $pings->count(); $i++) {
            $prev = $pings[$i - 1];
            $curr = $pings[$i];

            $distanceMeters = Geo::haversineMeters(
                (float) $prev->latitude,
                (float) $prev->longitude,
                (float) $curr->latitude,
                (float) $curr->longitude,
            );
            $minutesGap = $prev->recorded_at->diffInMinutes($curr->recorded_at);

            if ($distanceMeters <= self::STOP_RADIUS_METERS && $minutesGap >= self::EXCESSIVE_STOP_MINUTES) {
                $stops[] = [
                    'latitude' => $prev->latitude,
                    'longitude' => $prev->longitude,
                    'started_at' => $prev->recorded_at,
                    'ended_at' => $curr->recorded_at,
                    'duration_minutes' => $minutesGap,
                    'likely_app_backgrounded' => $lifecycleEvents->contains(
                        fn ($event) => $event->event === PodAppLifecycleEvent::EVENT_BACKGROUND
                            && $event->recorded_at->between($prev->recorded_at, $curr->recorded_at)
                    ),
                ];
            }
        }

        return $stops;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveDateRange(Request $request): array
    {
        $dateFrom = $request->query('date_from')
            ? Carbon::parse($request->query('date_from'))->startOfDay()
            : now()->startOfMonth();
        $dateTo = $request->query('date_to')
            ? Carbon::parse($request->query('date_to'))->endOfDay()
            : now()->endOfMonth();

        return [$dateFrom, $dateTo];
    }

    /**
     * Periode SEBELUMNYA, panjang sama, langsung mendahului $from tanpa
     * jeda/tumpang tindih — dipakai untuk tren.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function previousPeriod(Carbon $from, Carbon $to): array
    {
        // Dihitung lewat startOfDay() di kedua sisi (BUKAN diffInDays($from,
        // $to) langsung) — $to sudah endOfDay() (23:59:59), jadi diff
        // mentahnya bisa meleset dibanding jumlah hari kalender sungguhan.
        $lengthDays = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

        $prevTo = (clone $from)->subDay()->endOfDay();
        $prevFrom = (clone $prevTo)->subDays($lengthDays - 1)->startOfDay();

        return [$prevFrom, $prevTo];
    }

    /**
     * @return array{total_shipments: int, total_driving_minutes: int, excessive_stop_count: int, harsh_driving_event_count: int, speeding_episode_count: int, insufficient_rest_shift_count: int, night_driving_shipment_count: int}
     */
    public function aggregateDriverBehavior(PodDriver $driver, Carbon $dateFrom, Carbon $dateTo): array
    {
        $shipments = PodShipment::query()
            ->where('pod_driver_id', $driver->id)
            ->whereHas('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_MULAI)->whereBetween('recorded_at', [$dateFrom, $dateTo]))
            ->with(['tracking', 'locationPings', 'appLifecycleEvents'])
            ->get();

        $totalDrivingMinutes = 0;
        $excessiveStopCount = 0;
        $harshDrivingEventCount = 0;
        $speedingEpisodeCount = 0;
        $insufficientRestShiftCount = 0;
        $nightDrivingShipmentCount = 0;

        foreach ($shipments as $shipment) {
            $mulai = $shipment->tracking->firstWhere('status', PodTracking::STATUS_MULAI);
            $selesai = $shipment->tracking->firstWhere('status', PodTracking::STATUS_SELESAI);

            if ($mulai !== null) {
                $endpoint = $selesai?->recorded_at ?? now();
                $totalDrivingMinutes += $mulai->recorded_at->diffInMinutes($endpoint, absolute: true);

                $restHours = $this->hoursSinceLastCompletedShift($driver->id, $shipment->id, $mulai->recorded_at);
                if ($restHours !== null && $restHours < self::MIN_REST_HOURS_BETWEEN_SHIFTS) {
                    $insufficientRestShiftCount++;
                }
            }

            $excessiveStopCount += count($this->detectExcessiveStops($shipment->locationPings, $shipment->appLifecycleEvents));
            $harshDrivingEventCount += count($this->detectHarshDrivingEvents($shipment->locationPings));
            $speedingEpisodeCount += $this->countSpeedingEpisodes($shipment->locationPings);

            if ($shipment->locationPings->contains(fn (PodLocationPing $p) => $this->isNightDriving($p->recorded_at))) {
                $nightDrivingShipmentCount++;
            }
        }

        return [
            'total_shipments' => $shipments->count(),
            'total_driving_minutes' => $totalDrivingMinutes,
            'excessive_stop_count' => $excessiveStopCount,
            'harsh_driving_event_count' => $harshDrivingEventCount,
            'speeding_episode_count' => $speedingEpisodeCount,
            'insufficient_rest_shift_count' => $insufficientRestShiftCount,
            'night_driving_shipment_count' => $nightDrivingShipmentCount,
        ];
    }

    /**
     * Komposisi lengkap "rekap + tren" siap-JSON — dipakai TmsController
     * (behaviorSummary, dibungkus syop_driver_id/nama) DAN
     * DriverBehaviorController (endpoint driver-facing "statistik saya",
     * TIDAK dibungkus apa pun karena driver sudah tahu identitasnya
     * sendiri lewat token) supaya kedua jalur menghasilkan angka yang
     * PERSIS sama untuk periode yang sama.
     *
     * @return array{period: array{from: string, to: string}, total_shipments: int, total_driving_minutes: int, excessive_stop_count: int, harsh_driving_event_count: int, speeding_episode_count: int, insufficient_rest_shift_count: int, night_driving_shipment_count: int, previous_period: array}
     */
    public function summaryWithTrend(PodDriver $driver, Request $request): array
    {
        [$dateFrom, $dateTo] = $this->resolveDateRange($request);
        [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

        $current = $this->aggregateDriverBehavior($driver, $dateFrom, $dateTo);
        $previous = $this->aggregateDriverBehavior($driver, $prevFrom, $prevTo);

        return [
            'period' => ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()],
            ...$current,
            'previous_period' => [
                'period' => ['from' => $prevFrom->toDateString(), 'to' => $prevTo->toDateString()],
                ...$previous,
            ],
        ];
    }
}
