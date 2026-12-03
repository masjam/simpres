<?php

namespace App\Actions\Reports;

use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DailyAttendanceReportAction
{
    /**
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array{
     *     date: string,
     *     summary: array<string, int>,
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function execute(
        CarbonImmutable $date,
        ?int $classroomId = null,
        ?array $allowedClassroomIds = null,
    ): array {
        $dateStr = $date->setTimezone('Asia/Jakarta')->toDateString();

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->whereHas('activeEnrollment', function ($q) use ($classroomId, $allowedClassroomIds): void {
                if ($classroomId !== null) {
                    $q->where('classroom_id', $classroomId);
                } elseif ($allowedClassroomIds !== null) {
                    $q->whereIn('classroom_id', $allowedClassroomIds === [] ? [0] : $allowedClassroomIds);
                }
            })
            ->with(['activeEnrollment.classroom:id,name,grade_level'])
            ->orderBy('name')
            ->get(['id', 'nis', 'name']);

        $attendanceMap = $students->isNotEmpty()
            ? Attendance::query()
                ->whereIn('student_id', $students->pluck('id'))
                ->whereDate('date', $dateStr)
                ->get()
                ->keyBy('student_id')
            : collect();

        $summary = [
            'total' => $students->count(),
            'present' => 0,
            'late' => 0,
            'sick' => 0,
            'excused' => 0,
            'absent' => 0,
            'not_present_yet' => 0,
        ];

        $rows = $students->map(function (Student $student) use ($attendanceMap, &$summary): array {
            /** @var Attendance|null $att */
            $att = $attendanceMap->get($student->id);
            $status = $att?->status->value ?? 'not_present_yet';

            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'classroom_name' => $student->activeEnrollment?->classroom?->name ?? '-',
                'status' => $status,
                'status_label' => $att?->status->label() ?? 'Belum hadir',
                'check_in_at' => $att?->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'check_out_at' => $att?->check_out_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'late_minutes' => $att?->late_minutes ?? 0,
                'late_excused' => $att?->late_excused ?? false,
                'notes' => $att?->notes,
            ];
        })->values();

        return [
            'date' => $dateStr,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }
}
