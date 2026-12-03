<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SchoolSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::Admin->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school_name' => ['required', 'string', 'max:150'],
            'school_address' => ['nullable', 'string', 'max:255'],
            'school_phone' => ['nullable', 'string', 'max:50'],
            'principal_name' => ['nullable', 'string', 'max:150'],
            'principal_nip' => ['nullable', 'string', 'max:50'],
            'pdf_paper_size' => ['required', Rule::in(['a4', 'f4'])],
            'photo_retention_days' => ['required', 'integer', 'min:7', 'max:3650'],
            'pickup_open_minutes_before_dismissal' => ['required', 'integer', 'min:5', 'max:180'],
            'pickup_cooldown_minutes' => ['required', 'integer', 'min:1', 'max:60'],
        ];
    }
}
