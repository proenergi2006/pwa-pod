<?php

namespace App\Http\Requests;

use App\Models\PodPretripChecklist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pemeriksaan awal (layar 03/DETAIL PENGIRIMAN) sebelum milestone 'mulai'. */
class StorePretripChecklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dokumen_lengkap' => ['required', 'boolean'],
            'segel_sesuai' => ['required', 'boolean'],
            'kendaraan_siap' => ['required', 'boolean'],
            // Opsional demi kompatibilitas klien lama: tanpa 'jenis' = P2H berangkat.
            // P2H lengkap (PWA). Semua opsional agar klien lama (hanya 3 boolean) tetap berfungsi.
            'tipe_template' => ['sometimes', 'nullable', Rule::in(PodPretripChecklist::TIPE)],
            'odometer' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999999'],
            'detail' => ['sometimes', 'nullable', 'array'],
            'detail.items' => ['sometimes', 'array', 'max:200'],
            'detail.items.*.s' => ['required', Rule::in(PodPretripChecklist::HASIL)],
            'detail.items.*.c' => ['nullable', 'string', 'max:300'],
            'detail.identifikasi' => ['sometimes', 'array', 'max:10'],
            'detail.identifikasi.*' => ['boolean'],
            'detail.catatan' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'jenis' => ['sometimes', Rule::in([PodPretripChecklist::JENIS_BERANGKAT, PodPretripChecklist::JENIS_PULANG])],
        ];
    }

    /** Kunci butir hanya huruf/angka/titik (mis. b1.1, b8.9a, k2.3) — cegah kunci liar masuk ke JSON. */
    public function after(): array
    {
        return [function ($v) {
            foreach (array_keys((array) $this->input('detail.items', [])) as $k) {
                if (! preg_match('/^[bk]\d{1,2}\.\d{1,2}[a-z]?$/', (string) $k)) {
                    $v->errors()->add('detail.items', "Kode butir tidak valid: {$k}");
                    break;
                }
            }
        }];
    }
}
