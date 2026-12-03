<?php

namespace App\Http\Requests;

use App\Models\PodPhoto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FR-6.1–6.6. Foto bukti, jenis_foto: bongkaran | surat_jalan | meter_akhir | kendaraan_tiba. */
class StorePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'max:8192'],
            'jenis_foto' => ['required', Rule::in([
                PodPhoto::JENIS_BONGKARAN,
                PodPhoto::JENIS_SURAT_JALAN,
                PodPhoto::JENIS_METER_AKHIR,
                PodPhoto::JENIS_KENDARAAN_TIBA,
                PodPhoto::JENIS_SELFIE_BERANGKAT,
                PodPhoto::JENIS_SELFIE_PULANG,
                PodPhoto::JENIS_SEGEL,
                PodPhoto::JENIS_SAMPEL,
            ])],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
