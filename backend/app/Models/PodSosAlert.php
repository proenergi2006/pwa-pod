<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu kejadian tombol darurat/SOS driver — lihat migration
 * create_pod_sos_alerts_table. Log mentah saja; status tindak lanjut
 * disimpan di sisi TMS lewat mekanisme resolve notifikasi yang sudah ada.
 */
class PodSosAlert extends Model
{
    public const UPDATED_AT = null;

    public const JENIS_KECELAKAAN = 'kecelakaan';

    public const JENIS_MOGOK = 'mogok';

    public const JENIS_KESEHATAN = 'kesehatan';

    public const JENIS_KEAMANAN = 'keamanan';

    public const JENIS_LAINNYA = 'lainnya';

    public const JENIS_OPTIONS = [
        self::JENIS_KECELAKAAN,
        self::JENIS_MOGOK,
        self::JENIS_KESEHATAN,
        self::JENIS_KEAMANAN,
        self::JENIS_LAINNYA,
    ];

    protected $fillable = [
        'pod_driver_id', 'syop_id_dsd', 'jenis', 'note',
        'latitude', 'longitude', 'accuracy_m',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy_m' => 'float',
        'created_at' => 'datetime',
    ];

    public function driver()
    {
        return $this->belongsTo(PodDriver::class, 'pod_driver_id');
    }
}
