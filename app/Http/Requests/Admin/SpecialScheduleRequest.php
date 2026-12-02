<?php

namespace App\Http\Requests\Admin;

use App\Models\SpecialSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SpecialScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SpecialSchedule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $specialScheduleId = $this->route('special_schedule')?->id;

        return [
            'date' => [
                'required',
                'date',
                Rule::unique('special_schedules', 'date')
                    ->where('grade_level', $this->input('grade_level'))
                    ->ignore($specialScheduleId),
            ],
            'grade_level' => ['nullable', 'integer', 'between:1,6'],
            'name' => ['required', 'string', 'max:120'],
            'check_in_start' => ['required', 'date_format:H:i'],
            'on_time_until' => ['required', 'date_format:H:i', 'after:check_in_start'],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,120'],
            'check_out_start' => ['required', 'date_format:H:i', 'after:on_time_until'],
            'check_out_end' => ['required', 'date_format:H:i', 'after:check_out_start'],
            'is_active' => ['boolean'],
        ];
    }
}
