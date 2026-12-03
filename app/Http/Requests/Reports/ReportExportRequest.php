<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['daily', 'monthly', 'late_history', 'coaching'])],
            'format' => ['required', Rule::in(['pdf', 'excel'])],
            'paper_size' => ['nullable', Rule::in(['a4', 'f4'])],
            'date' => ['nullable', 'date'],
            'year' => ['nullable', 'integer', 'between:2024,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'status' => ['nullable', 'string', 'max:30'],
        ];
    }
}
