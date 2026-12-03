<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/** Header pengelompokan per terminal/hari. BUKAN unit shipment individual — lihat ShipmentExecution. */
class DeliverySheet extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_po_ds';

    protected $primaryKey = 'id_ds';

    public $timestamps = false;

    public function executions()
    {
        return $this->hasMany(ShipmentExecution::class, 'id_ds', 'id_ds');
    }
}
