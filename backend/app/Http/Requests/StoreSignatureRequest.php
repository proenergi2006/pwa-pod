<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-7.1–7.7. Tanda tangan digital + nama penandatangan (signer_name -> nama_penerima). */
class StoreSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'signature' => ['required', 'image', 'max:2048'],
            'nama_penerima' => ['required', 'string', 'max:150'],
            'jabatan_penerima' => ['nullable', 'string', 'max:150'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
