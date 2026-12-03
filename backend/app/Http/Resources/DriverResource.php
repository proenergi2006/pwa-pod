<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class DriverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $operational = $this->operationalDriver();

        return [
            'id' => $this->id,
            // Dipakai konsumen TMS (lihat App\Modules\Shipment di repo TMS,
            // pola sama dengan FleetMonitoringService) buat cross-reference
            // ke tabel driver lokal mereka sendiri (branch-scoping) — bukan
            // primary key OSPOD.
            'syop_driver_id' => $this->syop_driver_id,
            'nama' => $this->nama,
            'no_telepon' => $this->no_telepon,
            'email' => $operational?->email_driver,
            // Foto upload driver sendiri (foto_path, lokal) diprioritaskan
            // atas pro_master_driver.photo — sekali driver ganti foto lewat
            // app, itu jadi sumber kebenaran (proenergi read-only, lihat
            // migration add_foto_path_to_pod_drivers_table).
            'foto_url' => $this->foto_path
                ? Storage::disk('public')->url($this->foto_path)
                : $operational?->photo,
            'is_active' => $this->is_active,
            'face_enrolled' => (bool) $this->face_enrolled_at,
        ];
    }
}
