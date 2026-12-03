<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu titik GPS dari jejak berkelanjutan (bukan milestone) — lihat catatan
 * di migration create_pod_location_pings_table untuk batasan foreground-only.
 */
class PodLocationPing extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'latitude', 'longitude', 'accuracy_m', 'speed_kmh', 'recorded_at',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'accuracy_m' => 'decimal:2',
        'speed_kmh' => 'decimal:2',
        'recorded_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
