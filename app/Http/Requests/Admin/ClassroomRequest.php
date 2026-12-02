<?php

namespace App\Http\Requests\Admin;

use App\Models\Classroom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClassroomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Classroom::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $classroomId = $this->route('classroom')?->id;

        return [
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'grade_level' => ['required', 'integer', 'between:1,6'],
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('classrooms', 'name')
                    ->where('academic_year_id', $this->input('academic_year_id'))
                    ->ignore($classroomId),
            ],
            'homeroom_teacher_id' => ['nullable', 'exists:users,id'],
        ];
    }
}
