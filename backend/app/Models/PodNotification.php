<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu notifikasi in-app untuk driver — lihat migration
 * create_pod_notifications_table untuk alasan tabel ini terpisah dari
 * `notifications` milik TMS.
 */
class PodNotification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_driver_id', 'type', 'title', 'body', 'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function driver()
    {
        return $this->belongsTo(PodDriver::class, 'pod_driver_id');
    }
}
