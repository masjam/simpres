<?php

namespace App\Http\Requests\Admin;

use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Semester::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $semesterId = $this->route('semester')?->id;

        return [
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'number' => [
                'required',
                'integer',
                Rule::in([1, 2]),
                Rule::unique('semesters', 'number')
                    ->where('academic_year_id', $this->input('academic_year_id'))
                    ->ignore($semesterId),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ];
    }
}
