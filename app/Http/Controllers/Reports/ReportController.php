<?php

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\CoachingRecapReportAction;
use App\Actions\Reports\DailyAttendanceReportAction;
use App\Actions\Reports\LateHistoryReportAction;
use App\Actions\Reports\MonthlyMatrixReportAction;
use App\Enums\CoachingStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\User;
use App\Policies\ReportPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function daily(Request $request, DailyAttendanceReportAction $action, ReportPolicy $policy): Response
    {
        $user = $request->user();
        abort_unless($policy->viewAttendanceReports($user), 403);

        [$classrooms, $allowedClassroomIds, $selectedClassroomId] = $this->resolveClassroomScope($request, $user, $policy);
        $date = CarbonImmutable::parse($request->string('date')->trim()->value() ?: 'today', 'Asia/Jakarta');

        $report = $action->execute($date, $selectedClassroomId, $allowedClassroomIds);

        return Inertia::render('Reports/Daily', [
            'report' => $report,
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId,
            'canSelectAllClassrooms' => $policy->viewAllClassrooms($user),
        ]);
    }

    public function monthly(Request $request, MonthlyMatrixReportAction $action, ReportPolicy $policy): Response
    {
        $user = $request->user();
        abort_unless($policy->viewAttendanceReports($user), 403);

        [$classrooms, $allowedClassroomIds, $selectedClassroomId] = $this->resolveClassroomScope($request, $user, $policy);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $year = $request->integer('year') ?: $now->year;
        $month = $request->integer('month') ?: $now->month;

        $report = $action->execute($year, $month, $selectedClassroomId, $allowedClassroomIds);

        return Inertia::render('Reports/Monthly', [
            'report' => $report,
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId,
            'canSelectAllClassrooms' => $policy->viewAllClassrooms($user),
        ]);
    }

    public function lateHistory(Request $request, LateHistoryReportAction $action, ReportPolicy $policy): Response
    {
        $user = $request->user();
        abort_unless($policy->viewLateHistory($user), 403);

        [$classrooms, $allowedClassroomIds, $selectedClassroomId] = $this->resolveClassroomScope($request, $user, $policy);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $startDate = CarbonImmutable::parse($request->string('start_date')->trim()->value() ?: $now->startOfMonth()->toDateString(), 'Asia/Jakarta');
        $endDate = CarbonImmutable::parse($request->string('end_date')->trim()->value() ?: $now->toDateString(), 'Asia/Jakarta');

        $report = $action->execute($startDate, $endDate, $selectedClassroomId, $allowedClassroomIds);

        return Inertia::render('Reports/LateHistory', [
            'report' => $report,
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId,
            'canSelectAllClassrooms' => $policy->viewAllClassrooms($user),
        ]);
    }

    public function coaching(Request $request, CoachingRecapReportAction $action, ReportPolicy $policy): Response
    {
        $user = $request->user();
        abort_unless($policy->viewCoachingRecap($user), 403);

        [$classrooms, $allowedClassroomIds, $selectedClassroomId] = $this->resolveClassroomScope($request, $user, $policy);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $startDate = CarbonImmutable::parse($request->string('start_date')->trim()->value() ?: $now->startOfMonth()->toDateString(), 'Asia/Jakarta');
        $endDate = CarbonImmutable::parse($request->string('end_date')->trim()->value() ?: $now->toDateString(), 'Asia/Jakarta');
        $status = $request->string('status')->trim()->value() ?: null;

        $report = $action->execute($startDate, $endDate, $selectedClassroomId, $allowedClassroomIds, $status);

        return Inertia::render('Reports/Coaching', [
            'report' => $report,
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId,
            'selectedStatus' => $status,
            'statusOptions' => collect(CoachingStatus::cases())->map(fn (CoachingStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
        ]);
    }

    /**
     * @return array{0: Collection<int, Classroom>, 1: array<int, int>|null, 2: int|null}
     */
    private function resolveClassroomScope(Request $request, User $user, ReportPolicy $policy): array
    {
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        if ($policy->viewAllClassrooms($user)) {
            $classrooms = Classroom::query()
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name', 'grade_level']);

            $requestedId = $request->integer('classroom_id') ?: null;

            return [$classrooms, null, $requestedId];
        }

        $classrooms = $user->homeroomClassrooms()
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'name', 'grade_level']);

        $allowedIds = $classrooms->pluck('id')->all();
        $requestedId = $request->integer('classroom_id') ?: null;

        if ($requestedId !== null) {
            abort_unless(in_array($requestedId, $allowedIds, true), 403);
        } elseif ($classrooms->count() === 1) {
            $requestedId = $classrooms->first()->id;
        }

        return [$classrooms, $allowedIds, $requestedId];
    }
}
