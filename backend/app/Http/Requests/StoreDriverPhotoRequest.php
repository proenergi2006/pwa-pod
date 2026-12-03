<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-13. Foto profil driver, diunggah/diganti sendiri lewat app. */
class StoreDriverPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'max:8192'],
        ];
    }
}
