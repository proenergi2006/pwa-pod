<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Master driver/sopir. Tabel dikelola di luar Laravel (operational, data produksi).
 * READ-ONLY — bukan lagi model auth Sanctum (lihat App\Models\PodDriver untuk
 * kredensial login OSPOD, terpisah dari proenergi sejak 2083 dari 2084 driver
 * ternyata tidak punya no_telepon/email_driver/pin terisi).
 */
class Driver extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_master_transportir_sopir';

    protected $primaryKey = 'id_master';

    public $timestamps = false;

    protected $fillable = [];

    protected $hidden = ['pin'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function trips()
    {
        return $this->hasMany(PurchaseOrderDetail::class, 'sopir_po', 'id_master');
    }
}
