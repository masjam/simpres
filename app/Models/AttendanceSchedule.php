<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceSchedule extends Model
{
    protected $fillable = [
        'day_of_week',
        'grade_level',
        'check_in_start',
        'on_time_until',
        'late_tolerance_minutes',
        'check_out_start',
        'check_out_end',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'grade_level' => 'integer',
            'late_tolerance_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
