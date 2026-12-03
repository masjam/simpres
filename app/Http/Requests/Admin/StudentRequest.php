<?php

namespace App\Http\Requests\Admin;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Student::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $studentId = $this->route('student')?->id;

        return [
            'nis' => ['required', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($studentId)],
            'nisn' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'pronunciation_name' => ['nullable', 'string', 'max:150'],
            'birth_date' => ['required', 'date'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'status' => ['nullable', Rule::enum(StudentStatus::class)],
            'classroom_id' => ['required', 'exists:classrooms,id'],
            'rfid_uid' => ['nullable', 'string', 'regex:/^\d{10}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'rfid_uid.regex' => 'UID kartu RFID harus tepat 10 digit angka (125 kHz).',
        ];
    }
}
