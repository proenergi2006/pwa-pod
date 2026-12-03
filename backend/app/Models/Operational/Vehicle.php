<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Master kendaraan + nomor plat. PENTING — bukan `pro_master_mobil`
 * (audit 2026-09-10: tabel itu cuma berisi 33 baris legacy dan `mobil_po`
 * di pro_po_detail COCOK dengan id di sana hanya karena kebetulan rentang
 * angka rendah tumpang tindih, bukan relasi sungguhan — 338/35.349
 * pro_po_detail "match" lewat pro_master_mobil ternyata semuanya
 * menunjuk ke plat yang SALAH ketika dibandingkan manual, mis. mobil_po=1
 * selalu resolve ke "B 2852 SOV (JKT)" padahal plat asli kendaraan yang
 * ditugaskan berbeda-beda per trip). `pro_master_transportir_mobil` (kunci
 * `id_master`, kolom plat `nomor_plat`) resolve 35.102/35.349 (99,3%) —
 * sumber yang benar.
 */
class Vehicle extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_master_transportir_mobil';

    protected $primaryKey = 'id_master';

    public $timestamps = false;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
