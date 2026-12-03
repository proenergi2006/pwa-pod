<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Batch titik GPS jejak berkelanjutan (bukan milestone) — mobile mengirim
 * beberapa titik sekaligus (dikumpulkan lokal lalu di-flush berkala) supaya
 * tidak satu request per titik. Dibatasi 200 titik/batch (cukup untuk >1 jam
 * rekaman tiap 20 detik) supaya satu request tidak bisa dipakai membanjiri
 * tabel pod_location_pings.
 */
class StoreLocationPingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'array', 'min:1', 'max:200'],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy_m' => ['nullable', 'numeric'],
            // max:300 sekadar penjaga sanity (data GPS sampah/glitch bisa
            // melompat ratusan km/h sesaat) — bukan klaim kecepatan maksimum
            // kendaraan sesungguhnya.
            'points.*.speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'points.*.recorded_at' => ['required', 'date'],
        ];
    }
}
