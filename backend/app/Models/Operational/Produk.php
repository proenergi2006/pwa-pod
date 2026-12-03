<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Master jenis BBM (pro_master_produk) — dipakai untuk menampilkan jenis
 * produk yang dibawa driver di OSPOD (sebelumnya tidak disinkron sama
 * sekali, lihat SyopShipmentSyncService).
 */
class Produk extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_master_produk';

    protected $primaryKey = 'id_master';

    public $timestamps = false;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
