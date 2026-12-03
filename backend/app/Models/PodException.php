<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengecualian pengiriman, lokal (database `ospod`) — menggantikan Operational\PodException. */
class PodException extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'jenis', 'catatan', 'volume_realisasi', 'latitude', 'longitude', 'reported_at',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
    ];

    public const JENIS_PARTIAL = 'partial';

    public const JENIS_DITOLAK = 'ditolak';

    public const JENIS_CUSTOMER_TIDAK_ADA = 'customer_tidak_ada';

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
