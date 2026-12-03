<?php

namespace App\Http\Requests\Attendance;

use App\Enums\ConfirmationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmEarlyLeaveRequest extends FormRequest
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
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
