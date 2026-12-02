<?php

namespace App\Http\Requests\ParentAuth;

use Illuminate\Foundation\Http\FormRequest;

class ParentLoginRequest extends FormRequest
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
            'pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pin.regex' => 'PIN harus 6 digit angka.',
        ];
    }
}
