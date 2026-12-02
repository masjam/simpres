<?php

namespace App\Http\Requests\Admin;

use App\Models\AttendanceSchedule;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AttendanceSchedule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'grade_level' => ['required', 'integer', 'between:1,6'],
            'check_in_start' => ['required', 'date_format:H:i'],
            'on_time_until' => ['required', 'date_format:H:i', 'after:check_in_start'],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,120'],
            'check_out_start' => ['required', 'date_format:H:i', 'after:on_time_until'],
            'check_out_end' => ['required', 'date_format:H:i', 'after:check_out_start'],
            'is_active' => ['boolean'],
        ];
    }
}
