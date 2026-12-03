<?php

namespace App\Http\Resources;

use App\Models\PodPretripChecklist;
use App\Models\PodTracking;
use App\Services\DriverBehaviorService;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Merepresentasikan satu PodShipment (cache lokal dari pro_po_ds_detail) untuk
 * layar Home/Report (Bagian 6.2–6.11). `progress` dibangun dari milestone
 * status pod_tracking, sama seperti pola sebelumnya — bedanya sumber datanya
 * sekarang lokal (pod_db), bukan lagi proenergi.pro_pod_tracking.
 *
 * Bentuk JSON DIPERTAHANKAN identik dengan versi sebelumnya supaya aplikasi
 * Flutter tidak perlu diubah sama sekali (lihat mobile/lib/models/shipment.dart).
 */
class ShipmentResource extends JsonResource
{
    private const MILESTONES = [
        PodTracking::STATUS_MULAI => 'Mulai',
        PodTracking::STATUS_TIBA_TERMINAL => 'Sampai Lokasi Muat',
        PodTracking::STATUS_SELESAI_MUAT => 'Selesai Muat',
        PodTracking::STATUS_TIBA_CUSTOMER => 'Sampai Lokasi Bongkar',
        PodTracking::STATUS_SELESAI => 'Selesai Bongkar',
    ];

    /**
     * Delapan tahap (PWA): MILESTONES + Mulai Loading, Mulai Bongkar, Sampai di Pool. Dipisah dari MILESTONES karena klien Flutter memilih layar dari
     * milestone pertama yang belum tercapai di `progress` — menambah tahap di sana akan membuatnya salah layar.
     */
    private const MILESTONES_LENGKAP = [
        PodTracking::STATUS_MULAI => 'Mulai',
        PodTracking::STATUS_TIBA_TERMINAL => 'Sampai Lokasi Muat',
        PodTracking::STATUS_MULAI_LOADING => 'Mulai Loading',
        PodTracking::STATUS_SELESAI_MUAT => 'Selesai Muat',
        PodTracking::STATUS_TIBA_CUSTOMER => 'Sampai Lokasi Bongkar',
        PodTracking::STATUS_MULAI_BONGKAR => 'Mulai Bongkar',
        PodTracking::STATUS_SELESAI => 'Selesai Bongkar',
        PodTracking::STATUS_SAMPAI_POOL => 'Sampai di Pool',
    ];

    public function toArray(Request $request): array
    {
        $trackingByStatus = $this->tracking->keyBy('status');
        $latestStatus = $this->tracking->last()?->status;
        // Kompatibilitas: `status` lama tidak mengenal tahap baru -> dipetakan ke tahap lama terdekat.
        $legacyStatus = match ($latestStatus) {
            PodTracking::STATUS_MULAI_LOADING => PodTracking::STATUS_TIBA_TERMINAL,
            PodTracking::STATUS_MULAI_BONGKAR => PodTracking::STATUS_TIBA_CUSTOMER,
            PodTracking::STATUS_SAMPAI_POOL => PodTracking::STATUS_SELESAI,
            default => $latestStatus,
        };

        return [
            'id_dsd' => $this->syop_id_dsd,
            'nomor_do' => $this->nomor_do,
            'no_spj' => $this->no_spj,
            'status' => $legacyStatus ?? 'open',
            // Status sebenarnya (termasuk mulai_bongkar) untuk klien yang mengenalnya (PWA).
            'status_detail' => $latestStatus ?? 'open',
            'customer' => $this->customer,
            'tanggal_loading' => $this->tanggal_loading,
            'catatan' => $this->catatan,
            'driver' => $this->driver ? new DriverResource($this->driver) : null,
            'kendaraan' => $this->kendaraan_plat,
            // Dasar penentuan template P2H (kapasitas dari master kendaraan proenergi). Pemetaan:
            // 16 kl → FL/FM/FG · 8 & 5 kl → Dutro · 10 kl → FL/FM/FG atau UD Quester (ambigu, driver memilih
            // di antara dua) · selain itu → tidak diketahui (driver memilih bebas).
            'kapasitas_kl' => $this->kapasitas_kl,
            'tipe_p2h_opsi' => PodPretripChecklist::tipeUntukKapasitas($this->kapasitas_kl),
            // Volume BBM yang dibawa driver (pro_po_detail.volume_po, dicache saat
            // sinkron) vs realisasi bongkar yang diisi customer (realisasi_volume,
            // sekarang milik pod_shipments — lihat SyopShipmentSyncService).
            'volume_muatan_liter' => $this->volume_muatan_liter !== null ? (float) $this->volume_muatan_liter : null,
            // pro_master_produk via pro_po_detail.id_prd — lihat SyopShipmentSyncService.
            // Null kalau trip belum/tidak punya id_prd valid di sumbernya.
            'produk' => $this->jenis_produk ? [
                'jenis' => $this->jenis_produk,
                'merk' => $this->merk_produk,
            ] : null,
            // Nomor segel (proenergi.pro_po_ds_detail, lihat migration
            // add_segel_to_pod_shipments_table & SyopShipmentSyncService) —
            // acuan untuk driver saat mencentang "Segel tangki sesuai" di
            // Pemeriksaan Awal, sebelumnya cuma self-declare tanpa data
            // pembanding sama sekali. null kalau sumbernya memang kosong.
            'segel' => $this->segelInfo(),
            'realisasi_volume_liter' => $this->tgl_realisasi ? (float) $this->realisasi_volume : null,
            // Suhu BBM MENTAH saat realisasi (lihat migration
            // add_realisasi_suhu_to_pod_shipments_table untuk alasan kenapa ini
            // BUKAN hasil koreksi/konversi apa pun) — null kalau driver belum isi.
            'realisasi_suhu_celsius' => $this->realisasi_suhu_celsius !== null ? (float) $this->realisasi_suhu_celsius : null,
            'tgl_realisasi' => $this->tgl_realisasi,
            'lokasi_muat' => $this->terminal_nama ? [
                'nama' => $this->terminal_nama,
                'alamat' => $this->terminal_alamat,
                'latitude' => $this->terminal_lat,
                'longitude' => $this->terminal_lng,
            ] : null,
            // Titik bongkar: prioritas koordinat presisi hasil survei marketing
            // (pro_customer_lcr, lihat SyopShipmentSyncService::preciseCustomerLocations
            // — hanya terisi kalau customer punya tepat satu lokasi survei).
            // Kalau customer punya banyak lokasi survei (ambigu) atau belum
            // pernah disurvei, fallback ke GPS driver terakhir saat tiba
            // (lihat PRD FR-INT.3) — hanya tersedia SETELAH driver tiba.
            'lokasi_bongkar' => [
                'nama' => $this->customer,
                'alamat' => $this->customer_alamat,
                'latitude' => $this->customer_lat ?? $trackingByStatus->get(PodTracking::STATUS_TIBA_CUSTOMER)?->latitude,
                'longitude' => $this->customer_lng ?? $trackingByStatus->get(PodTracking::STATUS_TIBA_CUSTOMER)?->longitude,
            ],
            // Kontak PIC customer (proenergi.pro_customer_lcr.picustomer, lihat
            // SyopShipmentSyncService::customerContacts) — null kalau tidak ada
            // survei/kontak valid tersimpan, mobile app menyembunyikan tombol
            // Telepon/WhatsApp sepenuhnya daripada mengarang nomor.
            'customer_pic' => $this->customer_pic_telepon ? [
                'nama' => $this->customer_pic_nama,
                'telepon' => $this->customer_pic_telepon,
            ] : null,
            // latitude/longitude per titik ditambahkan supaya mobile bisa gambar
            // rute perjalanan driver di peta (Home/History) — sebelumnya tidak
            // diekspos sama sekali walau datanya sudah tersimpan di pod_tracking.
            'progress' => collect(self::MILESTONES)->map(function ($label, $status) use ($trackingByStatus) {
                $entry = $trackingByStatus->get($status);

                return [
                    'status' => $status,
                    'label' => $label,
                    'waktu' => $entry?->recorded_at,
                    'tercapai' => $entry !== null,
                    'latitude' => $entry?->latitude,
                    'longitude' => $entry?->longitude,
                ];
            })->values(),
            // Delapan tahap termasuk Mulai Loading, Mulai Bongkar, Sampai di Pool (PWA). `progress` di atas tetap lima tahap untuk klien lama.
            'progress_lengkap' => collect(self::MILESTONES_LENGKAP)->map(function ($label, $status) use ($trackingByStatus) {
                $entry = $trackingByStatus->get($status);

                return [
                    'status' => $status,
                    'label' => $label,
                    'waktu' => $entry?->recorded_at,
                    'tercapai' => $entry !== null,
                    'latitude' => $entry?->latitude,
                    'longitude' => $entry?->longitude,
                ];
            })->values(),
            // Jejak GPS berkelanjutan (BUKAN 5 milestone) — dipakai mobile untuk
            // gambar rute sebenarnya yang dilalui driver, bukan cuma garis lurus
            // antar milestone. Lihat catatan foreground-only di PodLocationPing.
            'jejak_lokasi' => $this->whenLoaded(
                'locationPings',
                fn () => $this->locationPings->map(fn ($p) => [
                    'latitude' => $p->latitude,
                    'longitude' => $p->longitude,
                    'recorded_at' => $p->recorded_at,
                ]),
            ),
            'foto' => ShipmentPhotoResource::collection($this->whenLoaded('photos')),
            'tanda_tangan' => $this->whenLoaded('signature', fn () => $this->signature ? [
                'nama_penerima' => $this->signature->nama_penerima,
                'jabatan_penerima' => $this->signature->jabatan_penerima,
                'url' => Storage::disk('public')->url($this->signature->file_path),
                'signed_at' => $this->signature->signed_at,
            ] : null),
            // Pemeriksaan awal sebelum 'mulai' — lihat migration
            // create_pod_pretrip_checklists_table & StorePretripChecklistRequest.
            'pretrip_checklist' => $this->whenLoaded('pretripChecklist', fn () => $this->pretripChecklist ? [
                'dokumen_lengkap' => $this->pretripChecklist->dokumen_lengkap,
                'segel_sesuai' => $this->pretripChecklist->segel_sesuai,
                'kendaraan_siap' => $this->pretripChecklist->kendaraan_siap,
                'recorded_at' => $this->pretripChecklist->recorded_at,
                'tipe_template' => $this->pretripChecklist->tipe_template,
                'odometer' => $this->pretripChecklist->odometer,
                'detail' => $this->pretripChecklist->detail,
            ] : null),
            // P2H PULANG (diisi lagi dengan selfie setelah selesai bongkar). null = belum diisi.
            'p2h_pulang' => $this->whenLoaded('p2hPulang', fn () => $this->p2hPulang ? [
                'dokumen_lengkap' => $this->p2hPulang->dokumen_lengkap,
                'segel_sesuai' => $this->p2hPulang->segel_sesuai,
                'kendaraan_siap' => $this->p2hPulang->kendaraan_siap,
                'recorded_at' => $this->p2hPulang->recorded_at,
                'tipe_template' => $this->p2hPulang->tipe_template,
                'odometer' => $this->p2hPulang->odometer,
                'detail' => $this->p2hPulang->detail,
            ] : null),
            'exception' => $this->whenLoaded('exception', fn () => $this->exception ? [
                'jenis' => $this->exception->jenis,
                'catatan' => $this->exception->catatan,
                'volume_realisasi' => $this->exception->volume_realisasi,
                'reported_at' => $this->exception->reported_at,
            ] : null),
            // Durasi turunan dari timestamp milestone yang SUDAH ADA (tidak ada
            // data baru yang direkam) — sebelumnya cuma bisa dihitung manual dari
            // 'progress' di sisi klien. Null kalau salah satu ujungnya belum
            // tercapai (mis. durasi_muat null sebelum 'selesai_muat').
            'durasi_menit' => [
                'muat' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_TIBA_TERMINAL, PodTracking::STATUS_SELESAI_MUAT),
                'bongkar' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_TIBA_CUSTOMER, PodTracking::STATUS_SELESAI),
                // Waktu membongkar sebenarnya (mulai_bongkar -> selesai); null bila klien tidak mengirim mulai_bongkar.
                'bongkar_aktual' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_MULAI_BONGKAR, PodTracking::STATUS_SELESAI),
                // Waktu loading sebenarnya (mulai_loading -> selesai_muat) dan perjalanan pulang (selesai -> sampai_pool).
                'loading_aktual' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_MULAI_LOADING, PodTracking::STATUS_SELESAI_MUAT),
                'perjalanan_pulang' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_SELESAI, PodTracking::STATUS_SAMPAI_POOL),
                'total' => $this->minutesBetween($trackingByStatus, PodTracking::STATUS_MULAI, PodTracking::STATUS_SELESAI),
            ],
            // SLA — estimasi dari proenergi (pro_po_detail.tgl_etl_po/tgl_eta_po,
            // di-cache saat sinkron, lihat SyopShipmentSyncService & migration
            // add_sla_estimates_to_pod_shipments_table) diadu dengan waktu AKTUAL
            // loading/delivered dari proenergi sendiri (pro_po_ds_detail.tanggal_loaded/
            // tanggal_delivered) — BUKAN milestone pod_tracking OSPOD, supaya SLA
            // tetap terhitung untuk shipment yang aktualnya dicatat lewat cara lain
            // (bukan lewat app driver). Field manapun null berarti datanya memang
            // tidak tersedia di proenergi untuk shipment ini — BUKAN "tepat waktu".
            'sla' => [
                'estimasi_loading' => $this->estimasi_loading_at,
                'aktual_loading' => $this->aktual_loading_at,
                'selisih_loading_menit' => $this->slaSelisihMenit($this->estimasi_loading_at, $this->aktual_loading_at),
                'terlambat_loading' => $this->slaTerlambat($this->estimasi_loading_at, $this->aktual_loading_at),
                'estimasi_tiba' => $this->estimasi_tiba_at,
                'aktual_tiba' => $this->aktual_delivered_at,
                'selisih_tiba_menit' => $this->slaSelisihMenit($this->estimasi_tiba_at, $this->aktual_delivered_at),
                'terlambat_tiba' => $this->slaTerlambat($this->estimasi_tiba_at, $this->aktual_delivered_at),
            ],
            // Jarak tempuh AKTUAL (jumlah segmen garis lurus antar titik jejak
            // GPS berturutan) — beda dari jarak garis-lurus tujuan-ke-posisi yang
            // dihitung mobile app sendiri untuk estimasi. Ini masih BUKAN jarak
            // rute jalan sungguhan (tidak ada integrasi routing API di project
            // ini), dan tunduk batasan foreground-only yang sama dengan
            // jejak_lokasi — kalau app driver sering di-minimize, jejaknya
            // jarang & jarak ini bisa jauh di bawah jarak sungguhan.
            'jarak_tempuh_km' => $this->whenLoaded(
                'locationPings',
                fn () => $this->totalTrackKm($this->locationPings),
            ),
            // Proxy KASAR "penyimpangan rute" — lihat catatan lengkap di
            // Geo::maxDeviationFromSegmentKm. Null (bukan 0) kalau salah
            // satu titik ujung (lokasi muat/bongkar) belum diketahui atau
            // belum ada jejak GPS — tidak mengarang angka dari data kosong.
            'rute_deviasi_maks_km' => $this->whenLoaded(
                'locationPings',
                fn () => $this->maxRouteDeviationKm($trackingByStatus),
            ),
            // Insiden perilaku UNTUK SHIPMENT INI SENDIRI (bukan agregat
            // per-driver-per-periode seperti TmsController::behaviorSummary,
            // dan bukan cuma-shipment-yang-sedang-berjalan seperti
            // TmsController::fleetPositions) — sebelumnya begitu shipment
            // 'selesai', insiden yang terjadi SELAMA pengiriman itu hilang
            // dari pandangan sama sekali (fleetPositions cuma tampilkan
            // shipment aktif, behaviorSummary cuma angka bulanan agregat).
            // Deteksi dipakai ULANG dari DriverBehaviorService — SATU
            // sumber kebenaran yang sama dengan TMS, bukan logika duplikat.
            'perilaku' => $this->whenLoaded(
                'locationPings',
                fn () => $this->behaviorForThisShipment($trackingByStatus),
            ),
        ];
    }

    /**
     * Dua mode di sumbernya (proenergi.pro_po_ds_detail): bernomor urut
     * (pre_segel + nomor_segel_awal..akhir, jumlah_segel > 0) ATAU
     * manual_segel (teks bebas, dipakai saat penomoran urut tidak berlaku
     * — mis. "SLW-0801&SLW-0802"). manual_segel diprioritaskan kalau diisi
     * (sumbernya sendiri yang memutuskan mode mana yang berlaku per baris).
     * null kalau kedua mode sama-sama kosong (segel belum dicatat sama
     * sekali di proenergi untuk shipment ini).
     *
     * @return array{jumlah: ?int, nomor: string}|null
     */
    private function segelInfo(): ?array
    {
        $manual = trim((string) $this->manual_segel);
        if ($manual !== '') {
            return [
                'jumlah' => $this->jumlah_segel ?: null,
                'nomor' => $manual,
            ];
        }

        if ($this->jumlah_segel && $this->pre_segel && $this->nomor_segel_awal) {
            $awal = "{$this->pre_segel}-{$this->nomor_segel_awal}";
            $akhir = $this->nomor_segel_akhir && $this->nomor_segel_akhir !== $this->nomor_segel_awal
                ? "{$this->pre_segel}-{$this->nomor_segel_akhir}"
                : null;

            return [
                'jumlah' => $this->jumlah_segel,
                'nomor' => $akhir !== null ? "{$awal} s/d {$akhir}" : $awal,
            ];
        }

        return null;
    }

    private function minutesBetween($trackingByStatus, string $fromStatus, string $toStatus): ?int
    {
        $from = $trackingByStatus->get($fromStatus)?->recorded_at;
        $to = $trackingByStatus->get($toStatus)?->recorded_at;

        if ($from === null || $to === null) {
            return null;
        }

        return $from->diffInMinutes($to, absolute: true);
    }

    /**
     * Positif = terlambat (aktual setelah estimasi) sekian menit, negatif =
     * lebih cepat dari estimasi. null kalau salah satu timestamp tidak ada.
     * Dihitung dari selisih epoch langsung (bukan Carbon::diffInMinutes
     * dengan $absolute), supaya tandanya tidak perlu ditebak dari urutan
     * argumen — cara ini juga tidak bergantung urutan pemanggilan.
     */
    private function slaSelisihMenit($estimasi, $aktual): ?int
    {
        if ($estimasi === null || $aktual === null) {
            return null;
        }

        return (int) round(($aktual->getTimestamp() - $estimasi->getTimestamp()) / 60);
    }

    private function slaTerlambat($estimasi, $aktual): ?bool
    {
        $selisih = $this->slaSelisihMenit($estimasi, $aktual);

        return $selisih === null ? null : $selisih > 0;
    }

    private function totalTrackKm($pings): float
    {
        $pings = $pings->values();
        $totalMeters = 0.0;

        for ($i = 1; $i < $pings->count(); $i++) {
            $totalMeters += Geo::haversineMeters(
                (float) $pings[$i - 1]->latitude,
                (float) $pings[$i - 1]->longitude,
                (float) $pings[$i]->latitude,
                (float) $pings[$i]->longitude,
            );
        }

        return round($totalMeters / 1000, 1);
    }

    private function maxRouteDeviationKm($trackingByStatus): ?float
    {
        $muatLat = $this->terminal_lat;
        $muatLng = $this->terminal_lng;
        $bongkarLat = $this->customer_lat ?? $trackingByStatus->get(PodTracking::STATUS_TIBA_CUSTOMER)?->latitude;
        $bongkarLng = $this->customer_lng ?? $trackingByStatus->get(PodTracking::STATUS_TIBA_CUSTOMER)?->longitude;

        if ($muatLat === null || $muatLng === null || $bongkarLat === null || $bongkarLng === null || $this->locationPings->isEmpty()) {
            return null;
        }

        return Geo::maxDeviationFromSegmentKm(
            (float) $muatLat,
            (float) $muatLng,
            (float) $bongkarLat,
            (float) $bongkarLng,
            $this->locationPings->map(fn ($p) => [(float) $p->latitude, (float) $p->longitude]),
        );
    }

    /**
     * Rest hours dihitung terhadap shift SEBELUM shipment ini (butuh
     * pod_driver_id + waktu 'mulai') — null kalau salah satunya tidak ada
     * (shipment belum dimulai, atau tidak terhubung ke driver). appLifecycleEvents
     * WAJIB sudah di-eager-load juga (lihat TmsController::shipmentDetail /
     * ShipmentController::show) — kalau tidak, detectExcessiveStops() akan
     * lazy-load per shipment (N+1) alih-alih pakai relasi yang sudah dimuat.
     */
    private function behaviorForThisShipment($trackingByStatus): array
    {
        $behavior = new DriverBehaviorService;
        $mulai = $trackingByStatus->get(PodTracking::STATUS_MULAI);

        $restHours = ($mulai !== null && $this->pod_driver_id !== null)
            ? $behavior->hoursSinceLastCompletedShift($this->pod_driver_id, $this->id, $mulai->recorded_at)
            : null;

        return [
            'harsh_driving_events' => $behavior->detectHarshDrivingEvents($this->locationPings),
            'stops' => $behavior->detectExcessiveStops($this->locationPings, $this->appLifecycleEvents),
            'speeding_episode_count' => $behavior->countSpeedingEpisodes($this->locationPings),
            'rest_hours_before_shift' => $restHours,
            'is_insufficient_rest' => $restHours !== null
                && $restHours < DriverBehaviorService::MIN_REST_HOURS_BETWEEN_SHIFTS,
            'is_night_driving' => $this->locationPings->contains(
                fn ($p) => $behavior->isNightDriving($p->recorded_at)
            ),
            // Konteks DARI DRIVER — lihat migration
            // add_perilaku_catatan_to_pod_shipments_table & ShipmentController::
            // storePerilakuCatatan. Kolom langsung di pod_shipments (bukan
            // turunan locationPings), tapi tetap ditaruh di sini (bukan
            // top-level) karena maknanya cuma relevan bersama data perilaku ini.
            'catatan_driver' => $this->perilaku_catatan,
            'catatan_driver_at' => $this->perilaku_catatan_at,
        ];
    }
}
