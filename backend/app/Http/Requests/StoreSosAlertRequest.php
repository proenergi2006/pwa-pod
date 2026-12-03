<?php

namespace App\Http\Requests;

use App\Models\PodSosAlert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tombol darurat/SOS driver — lihat migration create_pod_sos_alerts_table.
 * latitude/longitude WAJIB (beda dari StoreExceptionRequest yang
 * nullable) — SOS tanpa lokasi jauh lebih tidak berguna buat dispatcher
 * daripada foto/exception tanpa lokasi, jadi digerbangi di sini, bukan
 * dibiarkan lolos sebagai null.
 */
class StoreSosAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::in(PodSosAlert::JENIS_OPTIONS)],
            'note' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'id_dsd' => ['nullable', 'integer'],
        ];
    }
}
