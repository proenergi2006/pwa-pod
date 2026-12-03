<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Realisasi volume bongkar — diisi customer/driver saat bongkaran selesai
 * (pro_po_ds_detail.realisasi_volume). Diminta eksplisit oleh stakeholder
 * (di luar cakupan PRD Bagian 6 asli).
 */
class StoreRealizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'realisasi_volume' => ['required', 'numeric', 'min:0'],
            // Opsional & mentah (lihat migration add_realisasi_suhu_to_pod_shipments_table)
            // — rentang -50..100°C sekadar validasi sanity input, bukan batas fisik BBM.
            'suhu_celsius' => ['sometimes', 'numeric', 'min:-50', 'max:100'],
        ];
    }
}
