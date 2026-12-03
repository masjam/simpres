<?php

namespace App\Http\Controllers\Homeroom;

use App\Actions\Attendance\ConfirmEarlyLeaveAction;
use App\Actions\Attendance\ConfirmNotCheckedInAction;
use App\Actions\Attendance\ExcuseLateAction;
use App\Actions\Attendance\RecordExcusedAttendanceAction;
use App\Actions\Attendance\RecordManualAttendanceAction;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ConfirmEarlyLeaveRequest;
use App\Http\Requests\Attendance\ConfirmNotCheckedInRequest;
use App\Http\Requests\Attendance\ExcusedAttendanceRequest;
use App\Http\Requests\Attendance\ExcuseLateRequest;
use App\Http\Requests\Attendance\ManualAttendanceRequest;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Student;
use App\Policies\AttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeroomController extends Controller
{
    public function students(Request $request): Response
    {
        $user = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $classrooms = Classroom::query()
            ->when(! $user->hasRole(UserRole::Admin->value), fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'name', 'grade_level']);

        $selectedClassroomId = $request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0);

        $studentsQuery = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->when(
                $selectedClassroomId > 0,
                fn ($q) => $q->whereHas('activeEnrollment', fn ($e) => $e->where('classroom_id', $selectedClassroomId)),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->with(['activeEnrollment.classroom:id,name', 'activeRfidCard:id,student_id,uid'])
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $search)->orWhere('nis', 'like', $search));
            })
            ->orderBy('name');

        return Inertia::render('Homeroom/Students', [
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId ?: null,
            'students' => $this->paginateWithPerPage($studentsQuery, $request, 15),
            'filters' => $request->only(['search', 'classroom_id']),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $user = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $dateStr = $request->string('date')->trim()->value() ?: CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $classrooms = Classroom::query()
            ->when(! $user->hasRole(UserRole::Admin->value), fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'name', 'grade_level']);

        $selectedClassroomId = $request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0);

        $students = $selectedClassroomId > 0
            ? Student::query()
                ->where('status', StudentStatus::Active->value)
                ->whereHas('activeEnrollment', fn ($e) => $e->where('classroom_id', $selectedClassroomId))
                ->orderBy('name')
                ->get(['id', 'nis', 'name'])
            : collect();

        $attendanceMap = $students->isNotEmpty()
            ? Attendance::query()
                ->whereIn('student_id', $students->pluck('id'))
                ->whereDate('date', $dateStr)
                ->get()
                ->keyBy('student_id')
            : collect();

        $rows = $students->map(function (Student $student) use ($attendanceMap): array {
            /** @var Attendance|null $att */
            $att = $attendanceMap->get($student->id);

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'attendance_id' => $att?->id,
                'status' => $att?->status->value ?? 'not_present_yet',
                'status_label' => $att?->status->label() ?? 'Belum hadir',
                'check_in_at' => $att?->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'check_out_at' => $att?->check_out_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'late_minutes' => $att?->late_minutes ?? 0,
                'late_excused' => $att?->late_excused ?? false,
                'early_leave' => $att?->early_leave ?? false,
                'early_leave_status' => $att?->early_leave_status?->value,
                'not_checked_in' => $att?->not_checked_in ?? false,
                'not_checked_in_status' => $att?->not_checked_in_status?->value,
                'notes' => $att?->notes,
            ];
        })->values();

        return Inertia::render('Homeroom/Attendance', [
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId ?: null,
            'date' => $dateStr,
            'rows' => $rows,
            'statusOptions' => collect(AttendanceStatus::cases())->map(fn (AttendanceStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
        ]);
    }

    public function storeExcused(
        ExcusedAttendanceRequest $request,
        RecordExcusedAttendanceAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $student = Student::query()->with('activeEnrollment.classroom')->findOrFail($request->integer('student_id'));
        abort_unless($policy->manageHomeroomStudent($request->user(), $student), 403);

        $action->execute(
            $request->user(),
            $student,
            CarbonImmutable::parse($request->string('date')->value(), 'Asia/Jakarta'),
            AttendanceStatus::from($request->string('status')->value()),
            $request->string('notes')->value(),
            $request->file('attachment'),
        );

        return back()->with('status', "Keterangan {$student->name} berhasil disimpan.");
    }

    public function storeManual(
        ManualAttendanceRequest $request,
        RecordManualAttendanceAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $student = Student::query()->with('activeEnrollment.classroom')->findOrFail($request->integer('student_id'));
        abort_unless($policy->manageHomeroomStudent($request->user(), $student), 403);

        $date = CarbonImmutable::parse($request->string('date')->value() ?: 'today', 'Asia/Jakarta');
        $action->execute($request->user(), $student, $date, $request->validated());

        return back()->with('status', "Presensi {$student->name} berhasil diperbarui.");
    }

    public function updateAttendance(
        ManualAttendanceRequest $request,
        Attendance $attendance,
        RecordManualAttendanceAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $attendance->loadMissing('classroom', 'student.activeEnrollment.classroom');
        abort_unless($policy->manageHomeroomAttendance($request->user(), $attendance), 403);

        $action->execute(
            $request->user(),
            $attendance->student,
            CarbonImmutable::parse($attendance->date->format('Y-m-d'), 'Asia/Jakarta'),
            $request->validated(),
        );

        return back()->with('status', 'Koreksi presensi berhasil disimpan.');
    }

    public function confirmEarlyLeave(
        ConfirmEarlyLeaveRequest $request,
        Attendance $attendance,
        ConfirmEarlyLeaveAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $attendance->loadMissing('classroom');
        abort_unless($policy->manageHomeroomAttendance($request->user(), $attendance), 403);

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
        $attendance->loadMissing('classroom');
        abort_unless($policy->manageHomeroomAttendance($request->user(), $attendance), 403);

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

    public function excuseLate(
        ExcuseLateRequest $request,
        Attendance $attendance,
        ExcuseLateAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $attendance->loadMissing('classroom');
        abort_unless($policy->manageHomeroomAttendance($request->user(), $attendance), 403);

        $action->execute($request->user(), $attendance, $request->string('reason')->value());

        return back()->with('status', 'Pengecualian keterlambatan berhasil disimpan.');
    }
}
