<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-1.1/1.2. Field login diasumsikan no_telepon + pin — lihat PRD Bagian 5.2/10
 * (belum dikonfirmasi ke stakeholder, tabel pro_master_transportir_sopir tidak
 * punya kolom "username" eksplisit).
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_telepon' => ['required', 'string'],
            'pin' => ['required', 'string'],
        ];
    }
}
