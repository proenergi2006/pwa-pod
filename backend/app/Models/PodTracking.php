<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log milestone status + GPS, lokal (database `ospod`) — menggantikan
 * Operational\PodTracking (yang menulis ke `proenergi.pro_pod_tracking`).
 */
class PodTracking extends Model
{
    protected $table = 'pod_tracking';

    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'status', 'latitude', 'longitude', 'accuracy_m', 'recorded_at', 'created_by',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];

    public const STATUS_MULAI = 'mulai';

    public const STATUS_TIBA_TERMINAL = 'tiba_terminal';

    public const STATUS_SELESAI_MUAT = 'selesai_muat';

    public const STATUS_TIBA_CUSTOMER = 'tiba_customer';

    /** Driver mulai membongkar (setelah tiba_customer). Hanya dikirim klien PWA; klien lama langsung ke 'selesai'. */
    public const STATUS_MULAI_BONGKAR = 'mulai_bongkar';

    /** Driver mulai loading (setelah tiba_terminal). Hanya dikirim klien PWA. */
    public const STATUS_MULAI_LOADING = 'mulai_loading';

    /** Driver tiba kembali di pool setelah selesai bongkar. Hanya dikirim klien PWA. */
    public const STATUS_SAMPAI_POOL = 'sampai_pool';

    public const STATUS_SELESAI = 'selesai';

    /**
     * FK eksplisit WAJIB — nama relasi "shipment" bikin Eloquent menebak
     * kolom "shipment_id" kalau tidak disebutkan, padahal kolom
     * sesungguhnya "pod_shipment_id" (lihat $fillable). Ditemukan lewat
     * TmsController::hoursSinceLastCompletedShift yang query
     * whereHas('shipment', ...) — sebelum itu tidak ada kode yang benar-
     * benar mengandalkan relasi ini jadi tebakan salahnya tidak ketahuan.
     */
    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
