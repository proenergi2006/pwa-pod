<?php

namespace App\Http\Requests;

use App\Models\PodTracking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mencatat satu baris status pro_pod_tracking (FR-4.2, FR-9.2, FR-10.2, FR-11.2). */
class StoreTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                PodTracking::STATUS_MULAI,
                PodTracking::STATUS_TIBA_TERMINAL,
                PodTracking::STATUS_SELESAI_MUAT,
                PodTracking::STATUS_TIBA_CUSTOMER,
                PodTracking::STATUS_MULAI_BONGKAR,
                PodTracking::STATUS_MULAI_LOADING,
                PodTracking::STATUS_SAMPAI_POOL,
                PodTracking::STATUS_SELESAI,
            ])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric'],
        ];
    }
}
