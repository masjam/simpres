<?php

namespace App\Http\Requests\Kiosk;

use Illuminate\Foundation\Http\FormRequest;

class KioskSyncOfflineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('kiosk_device') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'taps' => ['required', 'array', 'min:1', 'max:200'],
            'taps.*.uuid' => ['required', 'uuid'],
            'taps.*.uid' => ['required', 'string', 'max:20'],
            'taps.*.tapped_at' => ['required', 'date'],
            'taps.*.clock_offset_seconds' => ['nullable', 'integer'],
            'taps.*.device_time' => ['nullable', 'date'],
            'taps.*.mode' => ['nullable', 'in:auto,in,out'],
        ];
    }
}
