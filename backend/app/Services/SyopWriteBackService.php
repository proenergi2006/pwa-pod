<?php

namespace App\Services;

use App\Models\PodShipment;
use App\Models\PodSyncLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tulis balik status penyelesaian ke proenergi.pro_po_ds_detail — pengecualian
 * SEMPIT dan disengaja terhadap "proenergi read-only" (PRD Bagian 5.2 revisi
 * ke-2, 9 September 2026): TIDAK membalik keputusan itu untuk seluruh sistem
 * (ShipmentExecution tetap $fillable=[] dan dipakai read-only di tempat lain),
 * cuma menulis 2 momen selesai lewat query builder langsung (bukan lewat
 * model itu) supaya sistem lain yang membaca pro_po_ds_detail.is_loaded/
 * is_delivered/tanggal_loaded/tanggal_delivered/realisasi_volume tetap dapat
 * sinyal terbaru dari POD.
 *
 * BEST-EFFORT SEPENUHNYA: kegagalan tulis (mis. kredensial staging/production
 * yang ternyata read-only — pertanyaan ini masih terbuka di
 * PERTANYAAN_STAKEHOLDER.md) TIDAK PERNAH menggagalkan alur driver di OSPOD
 * sendiri — ditangkap, dicatat ke pod_sync_logs + log aplikasi, alur lokal
 * (pod_tracking dkk. di pod_db) tetap jadi sumber kebenaran utama OSPOD
 * terlepas dari berhasil-tidaknya tulis balik ini.
 */
class SyopWriteBackService
{
    /** Dipanggil saat milestone 'selesai_muat' tercatat (FR-9). */
    public function markLoaded(PodShipment $shipment, Carbon $recordedAt): void
    {
        $this->write($shipment, 'mark_loaded', [
            'is_loaded' => 1,
            'tanggal_loaded' => $recordedAt,
            'jam_loaded' => $recordedAt->format('H:i'), // format sama dengan data SYOP (mis. "06:10")
        ]);
    }

    /** Dipanggil saat milestone 'selesai' (bongkar tuntas) tercatat (FR-11). */
    public function markDelivered(PodShipment $shipment, Carbon $recordedAt): void
    {
        $this->write($shipment, 'mark_delivered', [
            'is_delivered' => 1,
            'tanggal_delivered' => $recordedAt,
            'drop_point_end' => DB::raw('COALESCE(drop_point_end, '.DB::connection('operational')->getPdo()->quote($recordedAt->format('Y-m-d H:i:s')).')'),
            'realisasi_volume' => $shipment->realisasi_volume,
        ]);
    }

    private function write(PodShipment $shipment, string $syncType, array $values): void
    {
        $startedAt = now();

        try {
            $affected = DB::connection('operational')
                ->table('pro_po_ds_detail')
                ->where('id_dsd', $shipment->syop_id_dsd)
                ->update($values);

            PodSyncLog::create([
                'direction' => PodSyncLog::DIRECTION_POD_TO_SYOP,
                'sync_type' => $syncType,
                'status' => 'success',
                'record_count' => $affected,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            PodSyncLog::create([
                'direction' => PodSyncLog::DIRECTION_POD_TO_SYOP,
                'sync_type' => $syncType,
                'status' => 'failed',
                'record_count' => 0,
                'error_message' => $e->getMessage(),
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            Log::warning("SyopWriteBackService gagal tulis balik ({$syncType}) untuk id_dsd={$shipment->syop_id_dsd}: {$e->getMessage()}");
        }
    }
}
