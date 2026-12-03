<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Kontrak customer per PO (tabel pro_po_customer) — jembatan dari
 * ShipmentExecution.id_poc ke id_customer, dipakai untuk mencari koordinat
 * presisi lokasi bongkar di pro_customer_lcr (lihat SyopShipmentSyncService).
 */
class PoCustomer extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_po_customer';

    protected $primaryKey = 'id_poc';

    public $timestamps = false;

    protected $fillable = [];
}
