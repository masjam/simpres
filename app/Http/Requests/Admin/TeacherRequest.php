<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::Admin->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $teacherId = $this->route('teacher')?->id;

        $allowedRoles = [
            UserRole::Teacher->value,
            UserRole::HomeroomTeacher->value,
            UserRole::PicketTeacher->value,
            UserRole::Counselor->value,
            UserRole::Principal->value,
        ];

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($teacherId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => [$teacherId === null ? 'required' : 'nullable', 'string', 'min:8'],
            'is_active' => ['boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($allowedRoles)],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['integer', 'exists:classrooms,id'],
        ];
    }
}
