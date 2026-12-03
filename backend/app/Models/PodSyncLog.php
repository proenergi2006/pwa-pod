<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jejak audit sinkronisasi baca dari `proenergi` (dan nanti push ke TMS). */
class PodSyncLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'direction', 'sync_type', 'status', 'record_count', 'error_message', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public const DIRECTION_SYOP_TO_POD = 'syop_to_pod';

    public const DIRECTION_POD_TO_TMS = 'pod_to_tms';

    public const DIRECTION_POD_TO_SYOP = 'pod_to_syop';
}
