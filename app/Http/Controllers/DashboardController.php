<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Coaching;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = CarbonImmutable::now('Asia/Jakarta');
        $todayStr = $today->toDateString();

        $isSchoolWide = $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Principal->value,
            UserRole::PicketTeacher->value,
            UserRole::Counselor->value,
        ]);

        $homeroomClassroomIds = $user->hasRole(UserRole::HomeroomTeacher->value)
            ? $user->homeroomClassrooms()->pluck('id')->all()
            : [];

        $scopedClassroomIds = $isSchoolWide ? null : $homeroomClassroomIds;

        $totalStudents = $user->hasRole(UserRole::Parent->value) && ! $isSchoolWide && $homeroomClassroomIds === []
            ? $user->children()->count()
            : Student::query()
                ->where('status', StudentStatus::Active->value)
                ->when($scopedClassroomIds !== null, fn ($q) => $q->whereHas(
                    'activeEnrollment',
                    fn ($e) => $e->whereIn('classroom_id', $scopedClassroomIds === [] ? [0] : $scopedClassroomIds),
                ))
                ->count();

        $todayCounts = Attendance::query()
            ->whereDate('date', $todayStr)
            ->when($scopedClassroomIds !== null, fn ($q) => $q->whereIn(
                'classroom_id',
                $scopedClassroomIds === [] ? [0] : $scopedClassroomIds,
            ))
            ->when($user->hasRole(UserRole::Parent->value) && ! $isSchoolWide && $homeroomClassroomIds === [], fn ($q) => $q->whereIn(
                'student_id',
                $user->children()->pluck('students.id'),
            ))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pendingConfirmations = Attendance::query()
            ->whereDate('date', $todayStr)
            ->when($scopedClassroomIds !== null, fn ($q) => $q->whereIn(
                'classroom_id',
                $scopedClassroomIds === [] ? [0] : $scopedClassroomIds,
            ))
            ->where(fn ($q) => $q
                ->where('early_leave_status', ConfirmationStatus::Pending->value)
                ->orWhere('not_checked_in_status', ConfirmationStatus::Pending->value))
            ->count();

        $pendingCoachings = Coaching::query()
            ->where('status', CoachingStatus::Pending->value)
            ->when($scopedClassroomIds !== null, fn ($q) => $q->whereHas(
                'student.activeEnrollment',
                fn ($e) => $e->whereIn('classroom_id', $scopedClassroomIds === [] ? [0] : $scopedClassroomIds),
            ))
            ->count();

        $trendStart = $today->subDays(6);
        $trendRaw = Attendance::query()
            ->whereBetween('date', [$trendStart->toDateString(), $todayStr])
            ->where('counts_toward_attendance', true)
            ->when($scopedClassroomIds !== null, fn ($q) => $q->whereIn(
                'classroom_id',
                $scopedClassroomIds === [] ? [0] : $scopedClassroomIds,
            ))
            ->selectRaw('date, status, count(*) as total')
            ->groupBy('date', 'status')
            ->get();

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->subDays($i);
            $dStr = $d->toDateString();
            $dayRows = $trendRaw->filter(fn ($r) => $r->date->format('Y-m-d') === $dStr);

            $trend[] = [
                'date' => $dStr,
                'label' => $d->locale('id')->isoFormat('dd D'),
                'present' => (int) ($dayRows->firstWhere('status', AttendanceStatus::Present)?->total ?? 0),
                'late' => (int) ($dayRows->firstWhere('status', AttendanceStatus::Late)?->total ?? 0),
                'absent' => (int) ($dayRows->firstWhere('status', AttendanceStatus::Absent)?->total ?? 0),
            ];
        }

        return Inertia::render('Dashboard', [
            'today' => $todayStr,
            'stats' => [
                'total_students' => $totalStudents,
                'present' => (int) ($todayCounts[AttendanceStatus::Present->value] ?? 0),
                'late' => (int) ($todayCounts[AttendanceStatus::Late->value] ?? 0),
                'sick_excused' => (int) ($todayCounts[AttendanceStatus::Sick->value] ?? 0) + (int) ($todayCounts[AttendanceStatus::Excused->value] ?? 0),
                'absent' => (int) ($todayCounts[AttendanceStatus::Absent->value] ?? 0),
                'pending_confirmations' => $pendingConfirmations,
                'pending_coachings' => $pendingCoachings,
            ],
            'trend' => $trend,
        ]);
    }
}
