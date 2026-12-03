<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pemeriksaan awal (dokumen lengkap/segel tangki sesuai/kendaraan siap)
 * sebelum milestone 'mulai' — lihat migration create_pod_pretrip_checklists_table.
 */
class PodPretripChecklist extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'jenis', 'dokumen_lengkap', 'segel_sesuai', 'kendaraan_siap', 'recorded_at',
        'tipe_template', 'odometer', 'detail',
    ];

    protected $casts = [
        'dokumen_lengkap' => 'boolean',
        'segel_sesuai' => 'boolean',
        'kendaraan_siap' => 'boolean',
        'recorded_at' => 'datetime',
        'detail' => 'array',
    ];

    /** Tipe template yang masuk akal untuk kapasitas tangki (kl); [] = tidak diketahui. */
    public static function tipeUntukKapasitas(?int $kl): array
    {
        return match ($kl) {
            16 => ['fl'],
            8, 5 => ['dutro'],
            10 => ['fl', 'ud'],
            default => [],
        };
    }

    public const TIPE = ['fl', 'dutro', 'ud'];

    /** Hasil per butir: ok = √ baik/sesuai, x = tidak baik/kurang, o = perlu diperiksa mekanik, na = tidak ada. */
    public const HASIL = ['ok', 'x', 'o', 'na'];

    public const JENIS_BERANGKAT = 'berangkat';

    public const JENIS_PULANG = 'pulang';

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
