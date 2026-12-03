<?php

namespace App\Http\Requests;

use App\Models\PodException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fitur baru ditemukan di database operasional, belum ada di alur PRD Bagian 6
 * (lihat Bagian 10) — laporan pengiriman gagal/sebagian di lokasi bongkar.
 */
class StoreExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::in([
                PodException::JENIS_PARTIAL,
                PodException::JENIS_DITOLAK,
                PodException::JENIS_CUSTOMER_TIDAK_ADA,
            ])],
            'catatan' => ['required', 'string'],
            'volume_realisasi' => ['nullable', 'numeric'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
