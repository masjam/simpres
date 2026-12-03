<?php

namespace App\Http\Requests\Picket;

use App\Enums\CoachingStatus;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PicketCoachingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole([UserRole::Admin->value, UserRole::PicketTeacher->value]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(CoachingStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
