<?php

namespace App\Actions\Attendance;

use App\Models\AttendanceSchedule;
use App\Models\Holiday;
use App\Models\SpecialSchedule;
use Carbon\CarbonImmutable;

class ResolveScheduleForDateAction
{
    /**
     * Resolve effective attendance schedule and holiday status for a date and grade level.
     *
     * Priority: holidays -> special_schedules -> attendance_schedules (ISO day 1..7).
     *
     * @return array{
     *     is_holiday: bool,
     *     counts_toward_attendance: bool,
     *     holiday: Holiday|null,
     *     schedule: SpecialSchedule|AttendanceSchedule|null,
     *     source: string
     * }
     */
    public function execute(CarbonImmutable $date, ?int $gradeLevel): array
    {
        $dateStr = $date->setTimezone('Asia/Jakarta')->toDateString();

        $holiday = Holiday::query()
            ->whereDate('date', $dateStr)
            ->where(function ($query) use ($gradeLevel): void {
                $query->whereNull('grade_level');
                if ($gradeLevel !== null) {
                    $query->orWhere('grade_level', $gradeLevel);
                }
            })
            ->orderByRaw('grade_level IS NULL ASC')
            ->first();

        $special = SpecialSchedule::query()
            ->whereDate('date', $dateStr)
            ->where('is_active', true)
            ->where(function ($query) use ($gradeLevel): void {
                $query->whereNull('grade_level');
                if ($gradeLevel !== null) {
                    $query->orWhere('grade_level', $gradeLevel);
                }
            })
            ->orderByRaw('grade_level IS NULL ASC')
            ->first();

        if ($holiday !== null) {
            return [
                'is_holiday' => true,
                'counts_toward_attendance' => false,
                'holiday' => $holiday,
                'schedule' => $special,
                'source' => $special !== null ? 'holiday_special_schedule' : 'holiday',
            ];
        }

        if ($special !== null) {
            return [
                'is_holiday' => false,
                'counts_toward_attendance' => true,
                'holiday' => null,
                'schedule' => $special,
                'source' => 'special_schedule',
            ];
        }

        $regular = $gradeLevel !== null
            ? AttendanceSchedule::query()
                ->where('day_of_week', $date->setTimezone('Asia/Jakarta')->dayOfWeekIso)
                ->where('grade_level', $gradeLevel)
                ->where('is_active', true)
                ->first()
            : null;

        if ($regular !== null) {
            return [
                'is_holiday' => false,
                'counts_toward_attendance' => true,
                'holiday' => null,
                'schedule' => $regular,
                'source' => 'regular_schedule',
            ];
        }

        return [
            'is_holiday' => $date->setTimezone('Asia/Jakarta')->isWeekend(),
            'counts_toward_attendance' => false,
            'holiday' => null,
            'schedule' => null,
            'source' => 'unscheduled',
        ];
    }
}
