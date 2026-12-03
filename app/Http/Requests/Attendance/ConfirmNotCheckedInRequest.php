<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmNotCheckedInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ConfirmationStatus::Confirmed->value, ConfirmationStatus::Rejected->value])],
            'final_status' => [
                'required_if:decision,'.ConfirmationStatus::Rejected->value,
                'nullable',
                Rule::enum(AttendanceStatus::class),
            ],
            'note' => [
                'required_if:decision,'.ConfirmationStatus::Rejected->value,
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }
}
