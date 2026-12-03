<?php

namespace App\Http\Requests\Picket;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class PicketCoachingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole([UserRole::Admin->value, UserRole::PicketTeacher->value]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'coaching_type_id' => ['required', 'integer', 'exists:coaching_types,id'],
            'scheduled_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
