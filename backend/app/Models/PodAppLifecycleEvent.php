<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu event resumed/paused app selama shipment berjalan — lihat migration
 * create_pod_app_lifecycle_events_table.
 */
class PodAppLifecycleEvent extends Model
{
    public const EVENT_FOREGROUND = 'foreground';
    public const EVENT_BACKGROUND = 'background';

    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'event', 'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
