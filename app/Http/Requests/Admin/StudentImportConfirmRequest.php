<?php

namespace App\Http\Requests\Admin;

use App\Enums\Gender;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentImportConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Student::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.nis' => ['required', 'string', 'max:30', 'distinct', 'unique:students,nis'],
            'rows.*.nisn' => ['nullable', 'string', 'max:30'],
            'rows.*.name' => ['required', 'string', 'max:255'],
            'rows.*.nickname' => ['nullable', 'string', 'max:100'],
            'rows.*.pronunciation_name' => ['nullable', 'string', 'max:150'],
            'rows.*.birth_date' => ['required', 'date'],
            'rows.*.gender' => ['required', Rule::enum(Gender::class)],
            'rows.*.classroom_id' => ['required', 'exists:classrooms,id'],
            'rows.*.rfid_uid' => ['nullable', 'string', 'distinct', 'regex:/^\d{10}$/'],
        ];
    }
}
