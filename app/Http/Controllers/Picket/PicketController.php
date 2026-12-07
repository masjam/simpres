<?php

namespace App\Http\Controllers\Picket;

use App\Actions\Attendance\ConfirmEarlyLeaveAction;
use App\Actions\Attendance\ConfirmNotCheckedInAction;
use App\Actions\Attendance\RecordLateReasonAction;
use App\Actions\Attendance\RecordManualAttendanceAction;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\LateReasonType;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ConfirmEarlyLeaveRequest;
use App\Http\Requests\Attendance\ConfirmNotCheckedInRequest;
use App\Http\Requests\Attendance\LateReasonRequest;
use App\Http\Requests\Attendance\ManualAttendanceRequest;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingType;
use App\Models\Student;
use App\Policies\AttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PicketController extends Controller
{
    public function today(Request $request, AttendancePolicy $policy): Response
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $classroomId = $request->integer('classroom_id');

        $attendancesQuery = Attendance::query()
            ->with(['student:id,nis,name', 'classroom:id,name'])
            ->whereDate('date', $today)
            ->when($classroomId > 0, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->whereHas('student', fn ($s) => $s->where('name', 'like', $search)->orWhere('nis', 'like', $search));
            })
            ->latest('updated_at');

        $attendances = $this->paginateWithPerPage($attendancesQuery, $request, 15)
            ->through(fn (Attendance $att): array => [
                'id' => $att->id,
                'student_id' => $att->student_id,
                'nis' => $att->student?->nis,
                'student_name' => $att->student?->name,
                'classroom_name' => $att->classroom?->name,
                'status' => $att->status->value,
                'status_label' => $att->status->label(),
                'check_in_at' => $att->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'check_out_at' => $att->check_out_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'late_minutes' => $att->late_minutes,
                'late_reason_type' => $att->late_reason_type?->value,
                'late_reason_label' => $att->late_reason_type?->label(),
                'late_reason_note' => $att->late_reason_note,
                'early_leave' => $att->early_leave,
                'early_leave_status' => $att->early_leave_status?->value,
                'not_checked_in' => $att->not_checked_in,
                'not_checked_in_status' => $att->not_checked_in_status?->value,
            ]);

        $totalActiveStudents = Student::query()->where('status', StudentStatus::Active->value)->count();
        $todayStats = Attendance::query()
            ->whereDate('date', $today)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->with('activeEnrollment.classroom:id,name')
            ->orderBy('name')
            ->get(['id', 'nis', 'name'])
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'nis' => $s->nis,
                'name' => $s->name,
                'classroom_name' => $s->activeEnrollment?->classroom?->name,
            ]);

        return Inertia::render('Picket/Today', [
            'today' => $today,
            'lastUpdated' => CarbonImmutable::now('Asia/Jakarta')->format('H:i:s'),
            'attendances' => $attendances,
            'classrooms' => $classrooms,
            'students' => $students,
            'summary' => [
                'total_students' => $totalActiveStudents,
                'present' => (int) ($todayStats[AttendanceStatus::Present->value] ?? 0),
                'late' => (int) ($todayStats[AttendanceStatus::Late->value] ?? 0),
                'sick_excused' => (int) ($todayStats[AttendanceStatus::Sick->value] ?? 0) + (int) ($todayStats[AttendanceStatus::Excused->value] ?? 0),
                'pending_confirmations' => Attendance::query()
                    ->whereDate('date', $today)
                    ->where(fn ($q) => $q
                        ->where('early_leave_status', ConfirmationStatus::Pending->value)
                        ->orWhere('not_checked_in_status', ConfirmationStatus::Pending->value))
                    ->count(),
            ],
            'statusOptions' => collect(AttendanceStatus::cases())->map(fn (AttendanceStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'lateReasonOptions' => collect(LateReasonType::cases())->map(fn (LateReasonType $r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values(),
            'filters' => $request->only(['search', 'classroom_id', 'status']),
        ]);
    }

    public function storeManual(
        ManualAttendanceRequest $request,
        RecordManualAttendanceAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        abort_unless($policy->managePicket($request->user()), 403);

        $student = Student::query()->findOrFail($request->integer('student_id'));
        $date = CarbonImmutable::parse($request->string('date')->value() ?: 'today', 'Asia/Jakarta');
        $action->execute($request->user(), $student, $date, $request->validated());

        return back()->with('status', "Presensi manual {$student->name} berhasil dicatat.");
    }

    public function recordLateReason(
        LateReasonRequest $request,
        Attendance $attendance,
        RecordLateReasonAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        abort_unless($policy->managePicket($request->user()), 403);

        $action->execute(
            $request->user(),
            $attendance,
            LateReasonType::from($request->string('late_reason_type')->value()),
            $request->string('late_reason_note')->value() ?: null,
        );

        return back()->with('status', 'Alasan terlambat berhasil disimpan.');
    }

    public function confirmEarlyLeave(
        ConfirmEarlyLeaveRequest $request,
        Attendance $attendance,
        ConfirmEarlyLeaveAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        abort_unless($policy->managePicket($request->user()), 403);

        $action->execute(
            $request->user(),
            $attendance,
            ConfirmationStatus::from($request->string('decision')->value()),
            $request->string('note')->value() ?: null,
        );

        return back()->with('status', 'Status pulang cepat berhasil diperbarui.');
    }

    public function confirmNotCheckedIn(
        ConfirmNotCheckedInRequest $request,
        Attendance $attendance,
        ConfirmNotCheckedInAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        abort_unless($policy->managePicket($request->user()), 403);

        $finalStatus = $request->filled('final_status')
            ? AttendanceStatus::from($request->string('final_status')->value())
            : null;

        $action->execute(
            $request->user(),
            $attendance,
            ConfirmationStatus::from($request->string('decision')->value()),
            $finalStatus,
            $request->string('note')->value() ?: null,
        );

        return back()->with('status', 'Status tidak tap masuk berhasil diperbarui.');
    }

    public function lateStudents(Request $request, AttendancePolicy $policy): Response
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $classroomId = $request->integer('classroom_id');

        $musholaTypeId = CoachingType::query()
            ->where('name', 'Mengaji 5 menit di mushola')
            ->value('id');

        $lateQuery = Attendance::query()
            ->with([
                'student:id,nis,name',
                'classroom:id,name',
                'coachings' => fn ($q) => $q->when(
                    $musholaTypeId !== null,
                    fn ($sub) => $sub->where('coaching_type_id', $musholaTypeId),
                    fn ($sub) => $sub->whereRaw('1 = 0'),
                ),
            ])
            ->whereDate('date', $today)
            ->where('status', AttendanceStatus::Late->value)
            ->when($classroomId > 0, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->whereHas('student', fn ($s) => $s->where('name', 'like', $search)->orWhere('nis', 'like', $search));
            })
            ->orderByDesc('late_minutes')
            ->latest('check_in_at');

        $lateStudents = $this->paginateWithPerPage($lateQuery, $request, 15)
            ->through(function (Attendance $att): array {
                $musholaCoaching = $att->coachings->first();

                return [
                    'id' => $att->id,
                    'student_id' => $att->student_id,
                    'nis' => $att->student?->nis,
                    'student_name' => $att->student?->name,
                    'classroom_name' => $att->classroom?->name,
                    'check_in_at' => $att->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                    'late_minutes' => $att->late_minutes,
                    'musholla_quran_done' => $musholaCoaching?->status === CoachingStatus::Completed,
                    'late_reason_type' => $att->late_reason_type?->value,
                    'late_reason_label' => $att->late_reason_type?->label(),
                    'late_reason_note' => $att->late_reason_note,
                ];
            });

        return Inertia::render('Picket/LateStudents', [
            'today' => $today,
            'lateStudents' => $lateStudents,
            'classrooms' => $classrooms,
            'lateReasonOptions' => collect(LateReasonType::cases())->map(fn (LateReasonType $r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values(),
            'filters' => $request->only(['search', 'classroom_id']),
        ]);
    }

    public function toggleMushollaQuran(
        Request $request,
        Attendance $attendance,
        AttendancePolicy $policy,
    ): RedirectResponse {
        abort_unless($policy->managePicket($request->user()), 403);

        $validated = $request->validate([
            'completed' => ['required', 'boolean'],
        ]);

        $musholaType = CoachingType::query()->firstOrCreate(
            ['name' => 'Mengaji 5 menit di mushola'],
            [
                'description' => 'Pembinaan rohani membaca Al-Quran selama 5 menit saat istirahat.',
                'is_active' => true,
            ],
        );

        $completed = (bool) $validated['completed'];

        Coaching::query()->updateOrCreate(
            [
                'attendance_id' => $attendance->id,
                'coaching_type_id' => $musholaType->id,
            ],
            [
                'student_id' => $attendance->student_id,
                'scheduled_date' => $attendance->date,
                'status' => $completed ? CoachingStatus::Completed->value : CoachingStatus::Pending->value,
                'handled_by' => $completed ? $request->user()?->id : null,
                'completed_at' => $completed ? now() : null,
            ],
        );

        return back()->with(
            'status',
            $completed ? 'Mengaji 5 menit di musholah ditandai selesai.' : 'Status mengaji 5 menit di musholah dikembalikan ke belum.',
        );
    }
}
