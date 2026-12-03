<?php

namespace App\Actions\Reports;

use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Student;
use Carbon\CarbonImmutable;

class MonthlyMatrixReportAction
{
    public function __construct(private ResolveScheduleForDateAction $resolveSchedule) {}

    /**
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array<string, mixed>
     */
    public function execute(
        int $year,
        int $month,
        ?int $classroomId = null,
        ?array $allowedClassroomIds = null,
    ): array {
        $startDate = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');
        $endDate = $startDate->endOfMonth();
        $daysInMonth = $startDate->daysInMonth;

        $gradeLevel = $classroomId !== null
            ? Classroom::query()->whereKey($classroomId)->value('grade_level')
            : null;

        $daysMeta = [];
        $effectiveSchoolDays = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $current = $startDate->day($day);
            $resolved = $this->resolveSchedule->execute($current, $gradeLevel);
            $isNonAttendanceDay = ! $resolved['counts_toward_attendance'];

            if (! $isNonAttendanceDay) {
                $effectiveSchoolDays++;
            }

            $daysMeta[] = [
                'day' => $day,
                'date' => $current->toDateString(),
                'day_label' => $current->locale('id')->isoFormat('dd'),
                'is_holiday' => $isNonAttendanceDay,
                'holiday_name' => $resolved['holiday']?->name,
            ];
        }

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->whereHas('activeEnrollment', function ($q) use ($classroomId, $allowedClassroomIds): void {
                if ($classroomId !== null) {
                    $q->where('classroom_id', $classroomId);
                } elseif ($allowedClassroomIds !== null) {
                    $q->whereIn('classroom_id', $allowedClassroomIds === [] ? [0] : $allowedClassroomIds);
                }
            })
            ->with('activeEnrollment.classroom:id,name')
            ->orderBy('name')
            ->get(['id', 'nis', 'name']);

        $attendances = $students->isNotEmpty()
            ? Attendance::query()
                ->whereIn('student_id', $students->pluck('id'))
                ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
                ->get()
                ->groupBy('student_id')
            : collect();

        $rows = $students->map(function (Student $student) use ($attendances, $daysInMonth, $startDate, $effectiveSchoolDays): array {
            $studentAtts = ($attendances->get($student->id) ?? collect())
                ->keyBy(fn (Attendance $a): string => $a->date->format('Y-m-d'));

            $totals = [
                'present' => 0,
                'late' => 0,
                'sick' => 0,
                'excused' => 0,
                'absent' => 0,
            ];

            $cells = [];

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $dateKey = $startDate->day($day)->toDateString();
                /** @var Attendance|null $att */
                $att = $studentAtts->get($dateKey);

                if ($att === null) {
                    $cells[$day] = [
                        'code' => '-',
                        'check_in' => null,
                        'check_out' => null,
                        'counts' => true,
                    ];

                    continue;
                }

                $code = match ($att->status) {
                    AttendanceStatus::Present => 'H',
                    AttendanceStatus::Late => 'T',
                    AttendanceStatus::Sick => 'S',
                    AttendanceStatus::Excused => 'I',
                    AttendanceStatus::Absent => 'A',
                };

                if ($att->counts_toward_attendance) {
                    $totals[$att->status->value]++;
                }

                $cells[$day] = [
                    'code' => $code,
                    'status' => $att->status->value,
                    'check_in' => $att->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                    'check_out' => $att->check_out_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                    'counts' => $att->counts_toward_attendance,
                ];
            }

            $attendedDays = $totals['present'] + $totals['late'];
            $rate = $effectiveSchoolDays > 0
                ? round(($attendedDays / $effectiveSchoolDays) * 100, 1)
                : 0.0;

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'classroom_name' => $student->activeEnrollment?->classroom?->name ?? '-',
                'cells' => $cells,
                'totals' => $totals,
                'attendance_rate' => $rate,
            ];
        })->values();

        return [
            'year' => $year,
            'month' => $month,
            'month_label' => $startDate->locale('id')->isoFormat('MMMM YYYY'),
            'effective_school_days' => $effectiveSchoolDays,
            'days' => $daysMeta,
            'rows' => $rows,
        ];
    }
}
