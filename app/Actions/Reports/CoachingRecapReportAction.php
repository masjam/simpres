<?php

namespace App\Actions\Reports;

use App\Enums\CoachingStatus;
use App\Models\Coaching;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class CoachingRecapReportAction
{
    /**
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array{
     *     start_date: string,
     *     end_date: string,
     *     summary: array<string, int>,
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function execute(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        ?int $classroomId = null,
        ?array $allowedClassroomIds = null,
        ?string $status = null,
    ): array {
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        $records = Coaching::query()
            ->with([
                'student:id,nis,name',
                'student.activeEnrollment.classroom:id,name',
                'coachingType:id,name',
                'handler:id,name',
            ])
            ->whereBetween('scheduled_date', [$startStr, $endStr])
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($classroomId !== null, fn ($q) => $q->whereHas(
                'student.activeEnrollment',
                fn ($e) => $e->where('classroom_id', $classroomId),
            ))
            ->when($classroomId === null && $allowedClassroomIds !== null, fn ($q) => $q->whereHas(
                'student.activeEnrollment',
                fn ($e) => $e->whereIn('classroom_id', $allowedClassroomIds === [] ? [0] : $allowedClassroomIds),
            ))
            ->orderByDesc('scheduled_date')
            ->latest('id')
            ->get();

        $summary = [
            'total' => $records->count(),
            'pending' => $records->where('status', CoachingStatus::Pending)->count(),
            'completed' => $records->where('status', CoachingStatus::Completed)->count(),
            'absent' => $records->where('status', CoachingStatus::Absent)->count(),
            'cancelled' => $records->where('status', CoachingStatus::Cancelled)->count(),
        ];

        $rows = $records->map(fn (Coaching $c): array => [
            'id' => $c->id,
            'scheduled_date' => $c->scheduled_date->format('Y-m-d'),
            'nis' => $c->student?->nis ?? '-',
            'student_name' => $c->student?->name ?? '-',
            'classroom_name' => $c->student?->activeEnrollment?->classroom?->name ?? '-',
            'coaching_type_name' => $c->coachingType?->name ?? '-',
            'status' => $c->status->value,
            'status_label' => $c->status->label(),
            'handler_name' => $c->handler?->name ?? '-',
            'notes' => $c->notes,
        ])->values();

        return [
            'start_date' => $startStr,
            'end_date' => $endStr,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }
}
