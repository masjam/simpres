<?php

namespace App\Http\Requests\Counseling;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class CounselingNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole([UserRole::Admin->value, UserRole::Counselor->value]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'coaching_id' => ['nullable', 'integer', 'exists:coachings,id'],
            'note' => ['required', 'string', 'max:2000'],
            'followed_up_at' => ['nullable', 'date'],
        ];
    }
}
