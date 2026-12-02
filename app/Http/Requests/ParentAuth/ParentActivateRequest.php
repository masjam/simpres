<?php

namespace App\Http\Requests\ParentAuth;

use Illuminate\Foundation\Http\FormRequest;

class ParentActivateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nis' => ['required', 'string', 'max:30'],
            'birth_date' => ['required', 'date'],
            'activation_code' => ['required', 'string', 'max:20'],
            'parent_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'pin' => ['required', 'string', 'regex:/^\d{6}$/', 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pin.regex' => 'PIN wajib terdiri dari 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
        ];
    }
}
