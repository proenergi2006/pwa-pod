<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Batch event resumed/paused app (Flutter WidgetsBindingObserver) —
 * dikumpulkan lokal lalu di-flush berkala, sama seperti pola
 * StoreLocationPingsRequest. Dibatasi 50/batch — jauh lebih jarang daripada
 * titik GPS (cuma berubah saat app benar-benar dibuka/ditutup).
 */
class StoreAppLifecycleEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:50'],
            'events.*.event' => ['required', Rule::in(['foreground', 'background'])],
            'events.*.recorded_at' => ['required', 'date'],
        ];
    }
}
