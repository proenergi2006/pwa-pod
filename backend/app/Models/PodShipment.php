<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cache lokal shipment (padanan `proenergi.pro_po_ds_detail`), diisi oleh
 * SyopShipmentSyncService — lihat migration create_pod_shipments_table.
 */
class PodShipment extends Model
{
    protected $fillable = [
        'syop_id_dsd', 'syop_id_pod', 'pod_driver_id', 'no_spj', 'nomor_do', 'customer',
        'tanggal_loading', 'catatan', 'volume_muatan_liter', 'jenis_produk', 'merk_produk',
        'realisasi_volume', 'realisasi_suhu_celsius', 'tgl_realisasi',
        'is_cancel', 'is_loaded', 'is_delivered', 'kendaraan_plat', 'kapasitas_kl', 'terminal_nama', 'terminal_alamat', 'terminal_lat',
        'terminal_lng', 'customer_lat', 'customer_lng', 'customer_alamat', 'customer_pic_nama',
        'customer_pic_telepon', 'synced_from_syop_at',
        // Nomor segel — lihat migration add_segel_to_pod_shipments_table.
        'jumlah_segel', 'pre_segel', 'nomor_segel_awal', 'nomor_segel_akhir', 'manual_segel',
        // SLA — lihat migration add_sla_estimates_to_pod_shipments_table.
        'estimasi_loading_at', 'estimasi_tiba_at', 'aktual_loading_at', 'aktual_delivered_at',
        // Konteks driver atas insiden perilaku — lihat migration
        // add_perilaku_catatan_to_pod_shipments_table.
        'perilaku_catatan', 'perilaku_catatan_at',
    ];

    protected $casts = [
        'tanggal_loading' => 'date',
        'volume_muatan_liter' => 'decimal:2',
        'realisasi_volume' => 'decimal:4',
        'realisasi_suhu_celsius' => 'decimal:1',
        'tgl_realisasi' => 'datetime',
        'is_cancel' => 'boolean',
        'is_loaded' => 'boolean',
        'is_delivered' => 'boolean',
        'terminal_lat' => 'decimal:7',
        'terminal_lng' => 'decimal:7',
        'customer_lat' => 'decimal:7',
        'customer_lng' => 'decimal:7',
        'synced_from_syop_at' => 'datetime',
        'estimasi_loading_at' => 'datetime',
        'estimasi_tiba_at' => 'datetime',
        'aktual_loading_at' => 'datetime',
        'aktual_delivered_at' => 'datetime',
        'perilaku_catatan_at' => 'datetime',
    ];

    public function driver()
    {
        return $this->belongsTo(PodDriver::class, 'pod_driver_id');
    }

    public function tracking()
    {
        return $this->hasMany(PodTracking::class)->orderBy('recorded_at');
    }

    /** Jejak GPS berkelanjutan (bukan 5 milestone) — lihat PodLocationPing. */
    public function locationPings()
    {
        return $this->hasMany(PodLocationPing::class)->orderBy('recorded_at');
    }

    public function photos()
    {
        return $this->hasMany(PodPhoto::class);
    }

    public function signature()
    {
        return $this->hasOne(PodSignature::class);
    }

    public function exception()
    {
        return $this->hasOne(PodException::class);
    }

    public function document()
    {
        return $this->hasOne(PodDocument::class);
    }

    /** P2H BERANGKAT (sebelum mulai). Nama dipertahankan demi kompatibilitas. */
    public function pretripChecklist()
    {
        return $this->hasOne(PodPretripChecklist::class)->where('jenis', PodPretripChecklist::JENIS_BERANGKAT);
    }

    /** P2H PULANG (setelah selesai bongkar). */
    public function p2hPulang()
    {
        return $this->hasOne(PodPretripChecklist::class)->where('jenis', PodPretripChecklist::JENIS_PULANG);
    }

    /** Lihat migration create_pod_app_lifecycle_events_table. */
    public function appLifecycleEvents()
    {
        return $this->hasMany(PodAppLifecycleEvent::class)->orderBy('recorded_at');
    }

    /** Riwayat koreksi catatan/realisasi_volume — lihat migration create_pod_shipment_audit_logs_table. */
    public function auditLogs()
    {
        return $this->hasMany(PodShipmentAuditLog::class)->orderBy('recorded_at');
    }
}
