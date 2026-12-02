<?php

namespace App\Http\Requests\Admin;

use App\Models\KioskDevice;
use Illuminate\Foundation\Http\FormRequest;

class KioskDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', KioskDevice::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:120'],
        ];
    }
}
