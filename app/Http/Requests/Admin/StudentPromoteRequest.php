<?php

namespace App\Http\Requests\Admin;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

class StudentPromoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Student::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'graduate' => ['required', 'boolean'],
            'target_classroom_id' => ['required_if:graduate,false', 'nullable', 'exists:classrooms,id'],
        ];
    }
}
