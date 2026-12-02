<?php

namespace App\Http\Requests\Admin;

use App\Models\RfidCard;
use Illuminate\Foundation\Http\FormRequest;

class RfidCardAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', RfidCard::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'uid' => ['required', 'string', 'regex:/^\d{10}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'uid.regex' => 'UID kartu RFID harus tepat 10 digit angka (125 kHz).',
        ];
    }
}
