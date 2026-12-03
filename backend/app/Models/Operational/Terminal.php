<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Master lokasi muat. Satu-satunya master lokasi yang punya koordinat
 * lat/long terkonfirmasi (lihat PRD FR-INT.3) — dipakai untuk fitur
 * Directions ke titik muat (Bagian 6.3).
 */
class Terminal extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_master_terminal';

    protected $primaryKey = 'id_master';

    public $timestamps = false;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
