<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Akun login OSPOD (pod_drivers) untuk konsumsi TMS — lihat
 * TmsDriverController. `pin_hash` TIDAK PERNAH diekspos (sudah $hidden di
 * PodDriver, tapi dijaga eksplisit juga di sini supaya kontrak ini jujur
 * berdiri sendiri tanpa bergantung diam-diam pada $hidden model).
 */
class PodDriverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'syop_driver_id' => $this->syop_driver_id,
            'nama' => $this->nama,
            'no_telepon' => $this->no_telepon,
            'is_active' => $this->is_active,
            'failed_pin_attempts' => $this->failed_pin_attempts,
            // AuthController::MAX_ATTEMPTS/LOCK_MINUTES — locked_until di
            // masa lalu berarti kuncinya sudah kedaluwarsa (bukan terkunci
            // lagi), sama seperti pengecekan yang dipakai login() sendiri.
            'is_locked' => $this->locked_until !== null && $this->locked_until->isFuture(),
            'locked_until' => $this->locked_until,
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
        ];
    }
}
