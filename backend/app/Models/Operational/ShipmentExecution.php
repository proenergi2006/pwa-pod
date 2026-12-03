<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Unit shipment yang benar-benar dikerjakan driver (tabel pro_po_ds_detail).
 * Ini adalah "Shipment" yang dimaksud PRD Bagian 6 — bukan pro_po_ds.
 *
 * READ-ONLY sejak arsitektur pod_db terpisah diadopsi (lihat PRD Bagian 5.2
 * revisi ke-2 & SyopShipmentSyncService) — backend OSPOD tidak lagi menulis
 * apa pun ke `proenergi`, termasuk catatan/realisasi_volume yang sebelumnya
 * ditulis langsung ke sini. Data eksekusi (tracking/foto/tanda tangan/
 * exception/catatan/realisasi) sekarang hidup di App\Models\PodShipment dkk.
 */
class ShipmentExecution extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_po_ds_detail';

    protected $primaryKey = 'id_dsd';

    protected $fillable = [];

    public $timestamps = false;

    protected $casts = [
        'is_loaded' => 'boolean',
        'is_delivered' => 'boolean',
        'is_cancel' => 'boolean',
        'tanggal_loading' => 'date',
        'tanggal_loaded' => 'date',
        'tanggal_delivered' => 'datetime',
        'drop_point_start' => 'datetime',
        'drop_point_end' => 'datetime',
    ];

    public function deliverySheet()
    {
        return $this->belongsTo(DeliverySheet::class, 'id_ds', 'id_ds');
    }

    public function purchaseOrderDetail()
    {
        return $this->belongsTo(PurchaseOrderDetail::class, 'id_pod', 'id_pod');
    }

    /** Jembatan ke id_customer, dipakai mencari koordinat presisi di pro_customer_lcr. */
    public function poCustomer()
    {
        return $this->belongsTo(PoCustomer::class, 'id_poc', 'id_poc');
    }

    /** Nomor Surat Jalan diwarisi dari trip induk (lihat FR-INT.7). */
    public function getNoSpjAttribute(): ?string
    {
        return $this->purchaseOrderDetail?->no_spj;
    }
}
