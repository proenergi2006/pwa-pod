<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu perubahan field data pengiriman — lihat migration create_pod_shipment_audit_logs_table. */
class PodShipmentAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'field', 'old_value', 'new_value', 'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
