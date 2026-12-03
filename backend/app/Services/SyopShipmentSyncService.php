<?php

namespace App\Services;

use App\Models\Operational\CustomerLcr;
use App\Models\Operational\PurchaseOrderDetail;
use App\Models\PodDriver;
use App\Models\PodShipment;
use App\Models\PodSyncLog;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Satu-satunya titik akses baca ke skema `proenergi` untuk kebutuhan
 * penugasan shipment (pro_po_detail/pro_po_ds_detail), dipanggil sebelum
 * ShipmentController::index()/show() melayani permintaan driver — sync-on-read,
 * bukan job terjadwal terpisah (cukup untuk MVP; lihat PRD Bagian 5.2 revisi
 * ke-2 untuk latar belakang perubahan arsitektur read-only ini).
 */
class SyopShipmentSyncService
{
    public function syncForDriver(PodDriver $podDriver): int
    {
        $startedAt = now();
        $count = 0;

        try {
            $trips = PurchaseOrderDetail::query()
                ->where('sopir_po', $podDriver->syop_driver_id)
                ->with(['terminal', 'vehicle', 'penawaran.produk', 'shipmentExecutions.poCustomer'])
                ->get();

            $preciseLocations = $this->preciseCustomerLocations($trips);
            $contacts = $this->customerContacts($trips);

            foreach ($trips as $trip) {
                foreach ($trip->shipmentExecutions as $execution) {
                    if ($execution->is_cancel) {
                        // Dibatalkan di SYOP: yang belum pernah masuk tidak dibuat; yang sudah tersalin
                        // ditandai batal supaya hilang dari daftar tugas aktif (tidak "menggantung" di beranda).
                        PodShipment::where('syop_id_dsd', $execution->id_dsd)->where('is_cancel', false)->update(['is_cancel' => true]);

                        continue;
                    }

                    $shipment = PodShipment::firstOrNew(['syop_id_dsd' => $execution->id_dsd]);
                    $isNew = ! $shipment->exists;

                    $customerId = $execution->poCustomer?->id_customer;
                    $preciseLocation = $customerId !== null ? $preciseLocations->get($customerId) : null;
                    $contact = $customerId !== null ? $contacts->get($customerId) : null;

                    $shipment->fill([
                        'syop_id_pod' => $trip->id_pod,
                        'pod_driver_id' => $podDriver->id,
                        'no_spj' => $trip->no_spj,
                        'nomor_do' => $execution->nomor_do,
                        'customer' => $execution->sold_to,
                        'tanggal_loading' => $execution->tanggal_loading,
                        'volume_muatan_liter' => $trip->volume_po,
                        // Rantai id_prd -> pro_penawaran -> produk_tawar ->
                        // pro_master_produk — lihat Operational\Penawaran.
                        'jenis_produk' => $trip->penawaran?->produk?->jenis_produk,
                        'merk_produk' => $trip->penawaran?->produk?->merk_dagang,
                        'is_cancel' => (bool) $execution->is_cancel,
                        // Di-refresh SETIAP sync (beda dari catatan/realisasi_volume di
                        // bawah yang cuma sekali) — dipakai ShipmentController::index()
                        // utk "Tugas aktif" yang benar (bukan cuma "belum selesai
                        // menurut pod_tracking lokal", yang salah hitung shipment lama
                        // yang sudah kelar lewat cara lain sebelum OSPOD ada).
                        'is_loaded' => (bool) $execution->is_loaded,
                        'is_delivered' => (bool) $execution->is_delivered,
                        'kendaraan_plat' => $trip->vehicle?->nomor_plat,
                        'kapasitas_kl' => $trip->vehicle?->max_kap,
                        // Nomor segel (lihat migration add_segel_to_pod_shipments_table)
                        // — dari pro_po_ds_detail (execution), sama seperti is_loaded/
                        // is_delivered di atas, di-refresh SETIAP sync. Formatnya
                        // ("E-29 s/d E-32" vs manual_segel bebas teks) diputuskan di
                        // ShipmentResource::segelInfo(), bukan di sini — di sini
                        // murni salin mentah.
                        'jumlah_segel' => $execution->jumlah_segel,
                        'pre_segel' => $execution->pre_segel,
                        'nomor_segel_awal' => $execution->nomor_segel_awal,
                        'nomor_segel_akhir' => $execution->nomor_segel_akhir,
                        'manual_segel' => $execution->manual_segel,
                        'terminal_nama' => $trip->terminal?->nama_terminal,
                        'terminal_alamat' => $trip->terminal?->alamat_terminal,
                        'terminal_lat' => $trip->terminal?->latitude,
                        'terminal_lng' => $trip->terminal?->longitude,
                        // (float) cast, bukan string mentah: is_numeric() PHP menerima
                        // whitespace di sekitar angka (mis. " 106.793041"), tapi decimal
                        // caster Eloquent (Brick\Math) menolaknya mentah-mentah dan
                        // crash — cast ke float dulu supaya yang tersimpan selalu bersih.
                        'customer_lat' => $preciseLocation ? (float) $preciseLocation->latitude_lokasi : null,
                        'customer_lng' => $preciseLocation ? (float) $preciseLocation->longitude_lokasi : null,
                        // Alamat teks lengkap lokasi bongkar — dari baris LCR YANG SAMA
                        // dengan koordinat di atas (tunduk syarat ambiguitas yang sama,
                        // lihat preciseCustomerLocations), jadi ikut null kalau customer
                        // tidak punya tepat satu baris survei valid. trim(): alamat_survey
                        // sering diakhiri baris baru/spasi dari input manual surveyor.
                        'customer_alamat' => $preciseLocation && $preciseLocation->alamat_survey
                            ? trim($preciseLocation->alamat_survey)
                            : null,
                        'customer_pic_nama' => $contact['nama'] ?? null,
                        'customer_pic_telepon' => $contact['telepon'] ?? null,
                        'synced_from_syop_at' => now(),
                        // SLA (lihat migration add_sla_estimates_to_pod_shipments_table)
                        // — estimasi dari pro_po_detail (trip), aktual dari
                        // pro_po_ds_detail (execution). Di-refresh SETIAP sync
                        // sama seperti is_loaded/is_delivered di atas.
                        'estimasi_loading_at' => self::combineOperationalDateTime($trip->tgl_etl_po, $trip->jam_etl_po),
                        'estimasi_tiba_at' => self::combineOperationalDateTime($trip->tgl_eta_po, $trip->jam_eta_po),
                        'aktual_loading_at' => self::combineOperationalDateTime($execution->tanggal_loaded, $execution->jam_loaded),
                        // tanggal_delivered SUDAH datetime utuh di sumbernya
                        // (beda dari tanggal_loaded yang di-cast 'date' murni
                        // + jam_loaded terpisah) — tidak perlu digabung.
                        'aktual_delivered_at' => $execution->tanggal_delivered,
                    ]);

                    // catatan/realisasi_volume/tgl_realisasi jadi milik POD begitu
                    // shipment pertama kali disinkron — jangan ditimpa lagi supaya
                    // tidak menghapus input driver dengan data lama di proenergi.
                    if ($isNew) {
                        $shipment->catatan = $execution->catatan;
                        $shipment->realisasi_volume = $execution->realisasi_volume;
                        $shipment->tgl_realisasi = $execution->tgl_realisasi;
                    }

                    $shipment->save();
                    $count++;
                }
            }

            PodSyncLog::create([
                'direction' => PodSyncLog::DIRECTION_SYOP_TO_POD,
                'sync_type' => 'shipment_assignment',
                'status' => 'success',
                'record_count' => $count,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            PodSyncLog::create([
                'direction' => PodSyncLog::DIRECTION_SYOP_TO_POD,
                'sync_type' => 'shipment_assignment',
                'status' => 'failed',
                'record_count' => $count,
                'error_message' => $e->getMessage(),
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            throw $e;
        }

        return $count;
    }

    /**
     * Koordinat presisi lokasi bongkar dari survei marketing (pro_customer_lcr),
     * jauh lebih akurat daripada GPS driver saat tiba — tapi HANYA dipakai
     * kalau customer punya TEPAT SATU baris survei valid. ~21% customer (350
     * dari 1659 per audit manual) punya lebih dari satu baris (kemungkinan
     * cabang/gudang berbeda tanpa penanda lokasi aktif) — memilih otomatis
     * salah satu berisiko mengarahkan driver ke cabang yang salah, jadi
     * sisanya dibiarkan null (fallback ke GPS driver, lihat ShipmentResource).
     *
     * latitude_lokasi/longitude_lokasi adalah varchar bebas-format diisi
     * manual oleh surveyor — audit manual menemukan ~13% baris berisi data
     * kotor (mis. longitude "106.9473931,17" yang bukan angka desimal valid,
     * ada juga nilai di luar rentang lat/long yang masuk akal). Baris begitu
     * SEBELUMNYA bikin crash saat Eloquent cast ke decimal (NumberFormatException),
     * jadi divalidasi dulu di sini sebelum dipakai.
     *
     * Satu query untuk seluruh trip driver (bukan per-shipment) supaya tidak
     * N+1 — dipanggil sekali per syncForDriver().
     */
    private function preciseCustomerLocations($trips)
    {
        $customerIds = $trips
            ->flatMap(fn (PurchaseOrderDetail $trip) => $trip->shipmentExecutions)
            ->map(fn ($execution) => $execution->poCustomer?->id_customer)
            ->filter()
            ->unique();

        if ($customerIds->isEmpty()) {
            return collect();
        }

        return CustomerLcr::query()
            ->whereIn('id_customer', $customerIds)
            ->whereNotNull('latitude_lokasi')
            ->whereNotNull('longitude_lokasi')
            ->get()
            ->filter(fn (CustomerLcr $lcr) => self::isValidCoordinate($lcr->latitude_lokasi, $lcr->longitude_lokasi))
            ->groupBy('id_customer')
            ->filter(fn ($group) => $group->count() === 1)
            ->map(fn ($group) => $group->first());
    }

    /**
     * Kontak PIC customer (nama + telepon) dari survei marketing
     * (pro_customer_lcr.picustomer) untuk tombol Telepon/WhatsApp di layar
     * Detail Pengiriman — sebelumnya TIDAK ADA field ini sama sekali, tombol
     * kontak disembunyikan total (lihat komentar lama di
     * shipment_intro_screen.dart) karena mengarang nomor kontak berisiko
     * driver menghubungi pihak yang salah.
     *
     * Ambiguitas customer bercabang-banyak-LCR-row DIPERLAKUKAN LEBIH LONGGAR
     * daripada preciseCustomerLocations(): kalau semua baris LCR milik
     * customer itu yang punya kontak valid SEPAKAT pada nomor telepon yang
     * sama, dipakai (nama boleh beda kapitalisasi antar baris, telepon yang
     * jadi kunci kesepakatan). Kalau ada dua baris dengan nomor BERBEDA
     * (genuinely ambigu), tidak dipakai sama sekali — daripada driver
     * dengan percaya diri menghubungi PIC cabang yang salah. Ini lebih
     * longgar daripada aturan koordinat (yang mewajibkan TEPAT SATU baris
     * survei) karena salah nomor kontak cuma gagal terhubung/dial pihak yang
     * keliru, bukan mengarahkan truk ke lokasi fisik yang salah.
     */
    private function customerContacts($trips)
    {
        $customerIds = $trips
            ->flatMap(fn (PurchaseOrderDetail $trip) => $trip->shipmentExecutions)
            ->map(fn ($execution) => $execution->poCustomer?->id_customer)
            ->filter()
            ->unique();

        if ($customerIds->isEmpty()) {
            return collect();
        }

        return CustomerLcr::query()
            ->whereIn('id_customer', $customerIds)
            ->whereNotNull('picustomer')
            ->get(['id_customer', 'picustomer'])
            ->map(fn (CustomerLcr $lcr) => [
                'id_customer' => $lcr->id_customer,
                'contact' => self::extractPrimaryContact($lcr->picustomer),
            ])
            ->filter(fn (array $row) => $row['contact'] !== null)
            ->groupBy('id_customer')
            ->map(function ($rows) {
                $distinctPhones = $rows->pluck('contact.telepon')->unique();

                return $distinctPhones->count() === 1 ? $rows->first()['contact'] : null;
            })
            ->filter();
    }

    /**
     * public static: pure function, unit-testable tanpa koneksi 'operational'
     * (lihat tests/Unit/SyopShipmentSyncServiceTest.php). picustomer diisi
     * manual surveyor sebagai JSON array-of-object bebas-format, mis.
     * `[{"nama":"Rudi","posisi":"Purc","telepon":"081222537517"}]` — tapi
     * banyak baris cuma placeholder kosong `[{"nama":"-","posisi":"-",
     * "telepon":"-"}]` (audit manual: driver JANGAN diarahkan menghubungi
     * "-"). Ambil entri PERTAMA di array yang punya nama & telepon valid
     * (bukan placeholder, bukan JSON rusak).
     */
    public static function extractPrimaryContact(?string $picustomerJson): ?array
    {
        if (! $picustomerJson) {
            return null;
        }

        $decoded = json_decode($picustomerJson, true);
        if (! is_array($decoded)) {
            return null;
        }

        foreach ($decoded as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $nama = trim((string) ($entry['nama'] ?? ''));
            $telepon = self::normalizePhone($entry['telepon'] ?? null);

            if ($nama === '' || $nama === '-' || $telepon === null) {
                continue;
            }

            return ['nama' => $nama, 'telepon' => $telepon];
        }

        return null;
    }

    /**
     * Normalisasi nomor telepon PIC (format bebas hasil isian manual —
     * "(031) 3940440", "081222537517", "0343-482333 ", placeholder "-" dst.)
     * ke digit-only berawalan "0" (mis. "62812..." -> "0812..."), supaya
     * mobile app tidak perlu menduga-duga format lagi: tinggal ganti prefix
     * "0" -> "62" untuk link wa.me. Null untuk placeholder/nomor kosong/tidak
     * masuk akal (kepanjangan/kependekan) — DIPERLAKUKAN SAMA baik nomor HP
     * maupun kantor (keduanya valid untuk tombol "Telepon"; mobile app yang
     * memutuskan tombol WhatsApp hanya muncul kalau formatnya terlihat nomor
     * HP, lihat ShipmentContact di mobile/lib/models/shipment.dart).
     */
    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (! str_starts_with($digits, '0')) {
            $digits = '0'.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 14) {
            return null;
        }

        return $digits;
    }

    /**
     * public static: pure function tanpa dependency DB, supaya bisa
     * di-unit-test langsung tanpa perlu koneksi 'operational' (lihat
     * tests/Unit/SyopShipmentSyncServiceTest.php) — regresi data kotor di
     * pro_customer_lcr.latitude_lokasi/longitude_lokasi (varchar bebas-format
     * diisi manual surveyor) sempat lolos dua kali sebelum ketahuan lewat
     * testing manual: pertama nilai non-numerik ("106.94,17"), lalu whitespace
     * di sekitar angka valid (" 106.79") yang lolos is_numeric() PHP tapi
     * ditolak decimal caster Eloquent (Brick\Math).
     */
    public static function isValidCoordinate(?string $lat, ?string $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        return (float) $lat >= -90 && (float) $lat <= 90
            && (float) $lng >= -180 && (float) $lng <= 180;
    }

    /**
     * public static: pure function, unit-testable tanpa koneksi 'operational'
     * (lihat tests/Unit/SyopShipmentSyncServiceTest.php). Menggabungkan
     * kolom tanggal (date, bisa string "YYYY-MM-DD" mentah ATAU sudah
     * di-cast Carbon oleh model, mis. ShipmentExecution::tanggal_loaded)
     * dengan kolom jam varchar bebas-format (audit manual: kadang "HH:MM",
     * kadang "HH:MM:SS") jadi satu timestamp utuh.
     *
     * null untuk KOMBINASI APA PUN yang tidak lengkap/tidak masuk akal
     * (tanggal kosong/'0000-00-00', jam kosong/format tak dikenal) — SENGAJA
     * tidak menebak-nebak, supaya estimasi yang sebenarnya tidak ada di
     * proenergi tidak diam-diam muncul sebagai timestamp palsu di SLA.
     */
    public static function combineOperationalDateTime($date, ?string $time): ?Carbon
    {
        $dateStr = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date;

        if ($dateStr === '' || $dateStr === '0000-00-00') {
            return null;
        }

        $timeStr = trim((string) $time);
        if (preg_match('/^\d{1,2}:\d{2}$/', $timeStr)) {
            $timeStr .= ':00';
        }
        if (! preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $timeStr)) {
            return null;
        }

        try {
            return Carbon::parse("{$dateStr} {$timeStr}");
        } catch (Throwable) {
            return null;
        }
    }
}
