<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Penugasan satu trip ke driver + kendaraan. Membawa nomor Surat Jalan
 * (`no_spj`) — lihat PRD FR-INT.7: satu no_spj bisa menaungi beberapa
 * ShipmentExecution (id_dsd) bila multidrop_po aktif.
 */
class PurchaseOrderDetail extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_po_detail';

    protected $primaryKey = 'id_pod';

    public $timestamps = false;

    protected $casts = [
        'pod_approved' => 'boolean',
        'pod_rejected' => 'boolean',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class, 'id_po', 'id_po');
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class, 'sopir_po', 'id_master');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class, 'mobil_po', 'id_master');
    }

    public function terminal()
    {
        return $this->belongsTo(Terminal::class, 'terminal_po', 'id_master');
    }

    /**
     * id_prd BUKAN FK langsung ke pro_master_produk walau namanya terlihat
     * begitu — lihat catatan lengkap di Penawaran. Jenis BBM ada di
     * $this->penawaran->produk, bukan di sini langsung.
     */
    public function penawaran()
    {
        return $this->belongsTo(Penawaran::class, 'id_prd', 'id_penawaran');
    }

    public function shipmentExecutions()
    {
        return $this->hasMany(ShipmentExecution::class, 'id_pod', 'id_pod');
    }
}
