<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecialSchedule extends Model
{
    protected $fillable = [
        'date',
        'grade_level',
        'name',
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
            'date' => 'date:Y-m-d',
            'grade_level' => 'integer',
            'late_tolerance_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
