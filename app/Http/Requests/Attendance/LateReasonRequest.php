<?php

namespace App\Http\Requests\Attendance;

use App\Enums\LateReasonType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LateReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'late_reason_type' => ['required', Rule::enum(LateReasonType::class)],
            'late_reason_note' => ['nullable', 'required_if:late_reason_type,other', 'string', 'max:1000'],
        ];
    }
}
