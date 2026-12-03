<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Konteks driver atas insiden perilaku — lihat migration
 * add_perilaku_catatan_to_pod_shipments_table. 'catatan' NULLABLE (bukan
 * required) supaya driver bisa MENGHAPUS catatannya sendiri (kirim string
 * kosong/null) kalau berubah pikiran, bukan cuma bisa menambah.
 */
class StorePerilakuCatatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
