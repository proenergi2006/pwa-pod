<?php

namespace App\Services;

use App\Models\PodPhoto;
use App\Models\PodShipment;
use App\Models\PodTracking;
use App\Support\Geo;

/**
 * Metrik satu trip (satu SPJ) untuk modul Penilaian Driver di TMS — sumber
 * data: yang SUDAH direkam PWA/app driver (jejak GPS, milestone, P2H, foto,
 * tanda tangan, SLA). Murni baca & turunan; TIDAK menghitung skor — skor
 * dan bobotnya milik TMS (BRD Penilaian Driver, bab 8) supaya bisa diubah
 * Logistik Manager tanpa mengubah kode OSPOD. Deteksi perilaku memakai ulang
 * DriverBehaviorService (satu sumber kebenaran dengan Monitoring Live).
 *
 * Event yang dikembalikan bertipe sama dengan yang nanti dikirim perangkat
 * vendor (speeding, harsh_braking, harsh_acceleration, ...), supaya TMS
 * memperlakukan sumber 'pwa' dan 'vendor' lewat satu jalur.
 */
class TripMetricsService
{
    public function __construct(private readonly DriverBehaviorService $behavior) {}

    /** @return array<string, mixed> */
    public function forShipment(PodShipment $shipment): array
    {
        $tracking = $shipment->tracking->keyBy('status');
        $mulai = $tracking->get(PodTracking::STATUS_MULAI);
        $pings = $shipment->locationPings;

        $events = [];
        foreach ($this->behavior->speedingEpisodes($pings) as $episode) {
            $events[] = [
                'type' => 'speeding',
                'occurred_at' => $episode['started_at']->toIso8601String(),
                'latitude' => $episode['latitude'],
                'longitude' => $episode['longitude'],
                'speed_kmh' => $episode['max_speed_kmh'],
                'detail' => ['duration_seconds' => $episode['started_at']->diffInSeconds($episode['ended_at'])],
            ];
        }
        foreach ($this->behavior->detectHarshDrivingEvents($pings) as $harsh) {
            $events[] = [
                'type' => $harsh['type'] === 'pengereman' ? 'harsh_braking' : 'harsh_acceleration',
                'occurred_at' => $harsh['recorded_at']->toIso8601String(),
                'latitude' => $harsh['latitude'],
                'longitude' => $harsh['longitude'],
                'speed_kmh' => null,
                'detail' => ['delta_speed_kmh' => $harsh['delta_speed_kmh']],
            ];
        }
        foreach ($this->behavior->detectExcessiveStops($pings, $shipment->appLifecycleEvents) as $stop) {
            $events[] = [
                'type' => 'long_stop',
                'occurred_at' => $stop['started_at']->toIso8601String(),
                'latitude' => $stop['latitude'],
                'longitude' => $stop['longitude'],
                'speed_kmh' => null,
                'detail' => [
                    'duration_minutes' => $stop['duration_minutes'],
                    'likely_app_backgrounded' => $stop['likely_app_backgrounded'],
                ],
            ];
        }

        $restHours = ($mulai !== null && $shipment->pod_driver_id !== null)
            ? $this->behavior->hoursSinceLastCompletedShift($shipment->pod_driver_id, $shipment->id, $mulai->recorded_at)
            : null;

        $photoTypes = $shipment->photos->pluck('jenis_foto')->unique();
        $poolAt = $tracking->get(PodTracking::STATUS_SAMPAI_POOL)?->recorded_at;
        $selesaiAt = $tracking->get(PodTracking::STATUS_SELESAI)?->recorded_at;
        $sla = $this->sla($shipment);

        return [
            'id_dsd' => $shipment->syop_id_dsd,
            'no_spj' => $shipment->no_spj,
            'nomor_do' => $shipment->nomor_do,
            'customer' => $shipment->customer,
            'terminal' => $shipment->terminal_nama,
            'tujuan' => $shipment->customer_alamat,
            'driver' => [
                'syop_driver_id' => $shipment->driver?->syop_driver_id,
                'nama' => $shipment->driver?->nama,
            ],
            'kendaraan_plat' => $shipment->kendaraan_plat,
            'kapasitas_kl' => $shipment->kapasitas_kl,
            'mulai_at' => $mulai?->recorded_at?->toIso8601String(),
            'selesai_at' => $selesaiAt?->toIso8601String(),
            'sampai_pool_at' => $poolAt?->toIso8601String(),
            'km' => round($this->trackKm($pings), 2),
            'ping_count' => $pings->count(),
            'rest_hours_before_shift' => $restHours,
            'is_insufficient_rest' => $restHours !== null && $restHours < DriverBehaviorService::MIN_REST_HOURS_BETWEEN_SHIFTS,
            'is_night_driving' => $pings->contains(fn ($p) => $this->behavior->isNightDriving($p->recorded_at)),
            'events' => $events,
            // Fakta untuk dashboard TMS (Customer Experience, Fleet): volume, timestamp tiap tahap, e-POD, ETA.
            'facts' => [
                'volume_muat_l' => $shipment->volume_muatan_liter,
                'volume_realisasi_l' => $shipment->realisasi_volume,
                't' => $tracking->map(fn ($t) => $t->recorded_at?->toIso8601String())->all(),
                'signed_at' => $shipment->signature?->signed_at?->toIso8601String(),
                'eta_at' => $shipment->estimasi_tiba_at?->toIso8601String(),
                'delivered_at' => $shipment->aktual_delivered_at?->toIso8601String(),
            ],
            'sop' => [
                'tahap_lengkap' => $tracking->count(),
                'p2h_berangkat' => $shipment->pretripChecklist !== null,
                'p2h_pulang' => $shipment->p2hPulang !== null,
                'p2h_masalah_berangkat' => $this->p2hIssueCount($shipment->pretripChecklist?->detail),
                'p2h_masalah_pulang' => $this->p2hIssueCount($shipment->p2hPulang?->detail),
                'selfie_berangkat' => $photoTypes->contains(PodPhoto::JENIS_SELFIE_BERANGKAT),
                'selfie_pulang' => $photoTypes->contains(PodPhoto::JENIS_SELFIE_PULANG),
                'foto_bongkaran' => $photoTypes->contains(PodPhoto::JENIS_BONGKARAN),
                'tanda_tangan' => $shipment->signature !== null,
                'realisasi_volume' => $shipment->realisasi_volume !== null,
                'terlambat_loading' => $sla['loading'],
                'terlambat_tiba' => $sla['tiba'],
            ],
        ];
    }

    /** @return array{loading: bool|null, tiba: bool|null} null = estimasi/aktual tidak tersedia (BUKAN tepat waktu). */
    private function sla(PodShipment $s): array
    {
        $late = fn ($estimasi, $aktual) => ($estimasi && $aktual) ? $aktual->greaterThan($estimasi) : null;

        return [
            'loading' => $late($s->estimasi_loading_at, $s->aktual_loading_at),
            'tiba' => $late($s->estimasi_tiba_at, $s->aktual_delivered_at),
        ];
    }

    /** Jumlah item P2H bermasalah (status x = rusak, o = perlu perhatian); format detail.items.*.s (lihat StorePretripChecklistRequest). */
    private function p2hIssueCount(?array $detail): int
    {
        return collect($detail['items'] ?? [])
            ->filter(fn ($item) => in_array($item['s'] ?? null, ['x', 'o'], true))
            ->count();
    }

    private function trackKm($pings): float
    {
        $pings = $pings->values();
        $meters = 0.0;
        for ($i = 1; $i < $pings->count(); $i++) {
            $meters += Geo::haversineMeters(
                (float) $pings[$i - 1]->latitude, (float) $pings[$i - 1]->longitude,
                (float) $pings[$i]->latitude, (float) $pings[$i]->longitude,
            );
        }

        return $meters / 1000;
    }
}
