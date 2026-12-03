<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/** Header PO. Tidak berisi customer langsung — lihat PurchaseOrderDetail/ShipmentExecution. */
class PurchaseOrder extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_po';

    protected $primaryKey = 'id_po';

    public $timestamps = false;

    public function details()
    {
        return $this->hasMany(PurchaseOrderDetail::class, 'id_po', 'id_po');
    }
}
