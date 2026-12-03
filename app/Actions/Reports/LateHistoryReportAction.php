<?php

namespace App\Actions\Reports;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class LateHistoryReportAction
{
    /**
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array{
     *     start_date: string,
     *     end_date: string,
     *     summary: array{total_incidents: int, total_minutes: int, unique_students: int},
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function execute(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        ?int $classroomId = null,
        ?array $allowedClassroomIds = null,
    ): array {
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        $records = Attendance::query()
            ->with(['student:id,nis,name', 'classroom:id,name'])
            ->where('status', AttendanceStatus::Late->value)
            ->where('counts_toward_attendance', true)
            ->whereBetween('date', [$startStr, $endStr])
            ->when($classroomId !== null, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($classroomId === null && $allowedClassroomIds !== null, fn ($q) => $q->whereIn(
                'classroom_id',
                $allowedClassroomIds === [] ? [0] : $allowedClassroomIds,
            ))
            ->orderByDesc('date')
            ->get();

        $grouped = $records->groupBy('student_id')->map(function (Collection $items): array {
            /** @var Attendance $first */
            $first = $items->first();

            return [
                'student_id' => $first->student_id,
                'nis' => $first->student?->nis ?? '-',
                'name' => $first->student?->name ?? '-',
                'classroom_name' => $first->classroom?->name ?? '-',
                'late_count' => $items->count(),
                'total_minutes' => (int) $items->sum('late_minutes'),
                'excused_count' => $items->where('late_excused', true)->count(),
                'last_late_date' => $first->date->format('Y-m-d'),
            ];
        })->sortByDesc('late_count')->values();

        return [
            'start_date' => $startStr,
            'end_date' => $endStr,
            'summary' => [
                'total_incidents' => $records->count(),
                'total_minutes' => (int) $records->sum('late_minutes'),
                'unique_students' => $grouped->count(),
            ],
            'rows' => $grouped,
        ];
    }
}
