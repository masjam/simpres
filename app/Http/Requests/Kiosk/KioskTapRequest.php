<?php

namespace App\Http\Requests\Kiosk;

use Illuminate\Foundation\Http\FormRequest;

class KioskTapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('kiosk_device') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'uid' => ['required', 'string', 'max:20'],
            'tapped_at' => ['required', 'date'],
            'clock_offset_seconds' => ['nullable', 'integer'],
            'device_time' => ['nullable', 'date'],
            'mode' => ['nullable', 'in:auto,in,out'],
        ];
    }
}
