<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Referensi PDF POD hasil generate (Bagian 6.14 / 7.2 PRD). `pod_shipment_id`
 * sekarang FK sungguhan ke pod_shipments (satu database yang sama) — sebelumnya
 * berupa id_dsd lepas tanpa constraint karena merujuk ke proenergi lintas koneksi.
 */
class PodDocument extends Model
{
    protected $fillable = [
        'pod_shipment_id',
        'no_spj',
        'pdf_url',
        'generated_at',
    ];

    protected $casts = [
        'generated_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
