<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ShipmentPhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jenis_foto' => $this->jenis_foto,
            'url' => Storage::disk('public')->url($this->file_path),
            'taken_at' => $this->taken_at,
            // Validasi lokasi KASAR, bukan geofence enforced — lihat migration
            // add_geofence_to_pod_photos_table. lokasi_valid null = tidak bisa
            // dihitung (bukan "valid secara default").
            'jarak_dari_tujuan_meter' => $this->jarak_dari_tujuan_meter !== null
                ? (float) $this->jarak_dari_tujuan_meter
                : null,
            'lokasi_valid' => $this->lokasi_valid,
        ];
    }
}
