<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto bukti, lokal (database `ospod`) — menggantikan Operational\PodPhoto. */
class PodPhoto extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pod_shipment_id', 'jenis_foto', 'file_path', 'latitude', 'longitude', 'taken_at',
        'jarak_dari_tujuan_meter', 'lokasi_valid',
    ];

    protected $casts = [
        'taken_at' => 'datetime',
        'jarak_dari_tujuan_meter' => 'decimal:1',
        'lokasi_valid' => 'boolean',
    ];

    public const JENIS_BONGKARAN = 'bongkaran';

    public const JENIS_SURAT_JALAN = 'surat_jalan';

    /** Foto meter akhir saat bongkar (layar "Bukti Penerimaan" redesign). */
    public const JENIS_METER_AKHIR = 'meter_akhir';

    /** Foto kendaraan saat tiba di lokasi (layar "Tiba di Lokasi" redesign). */
    public const JENIS_KENDARAAN_TIBA = 'kendaraan_tiba';

    /** Selfie driver saat mengisi P2H (sebelum berangkat / setelah pulang dari bongkar). */
    public const JENIS_SELFIE_BERANGKAT = 'selfie_berangkat';

    public const JENIS_SELFIE_PULANG = 'selfie_pulang';

    /** Wajib saat selesai muat: dokumen (surat_jalan), segel, sampel. */
    public const JENIS_SEGEL = 'segel';

    public const JENIS_SAMPEL = 'sampel';

    public function shipment()
    {
        return $this->belongsTo(PodShipment::class, 'pod_shipment_id');
    }
}
