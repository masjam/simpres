<?php

namespace Database\Factories;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        $date = now()->format('Y-m-d');

        return [
            'student_id' => Student::factory(),
            'classroom_id' => Classroom::factory(),
            'date' => $date,
            'status' => AttendanceStatus::Present->value,
            'check_in_at' => now()->setTime(6, 55),
            'check_out_at' => now()->setTime(12, 30),
            'late_minutes' => 0,
            'late_excused' => false,
            'not_checked_out' => false,
            'not_checked_in' => false,
            'early_leave' => false,
            'counts_toward_attendance' => true,
            'is_status_locked' => false,
            'is_check_in_locked' => false,
            'is_check_out_locked' => false,
            'source' => AttendanceSource::Kiosk->value,
        ];
    }
}
