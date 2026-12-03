<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tanda tangan digital, lokal (database `ospod`) — menggantikan Operational\PodSignature. */
class PodSignature extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'nama_penerima', 'jabatan_penerima', 'file_path', 'latitude', 'longitude', 'signed_at',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
