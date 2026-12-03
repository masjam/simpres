<?php

namespace App\Http\Controllers\Teacher;

use App\Actions\Attendance\RecordExcusedAttendanceAction;
use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ExcusedAttendanceRequest;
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

class TeacherAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $dateStr = $request->string('date')->trim()->value() ?: CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $classrooms = $user->hasRole(UserRole::Admin->value)
            ? Classroom::query()
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name'])
            : $user->assignedClassrooms()
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['classrooms.id', 'classrooms.name']);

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
                'status' => $att?->status->value ?? 'not_present_yet',
                'status_label' => $att?->status->label() ?? 'Belum hadir',
                'notes' => $att?->notes,
            ];
        })->values();

        return Inertia::render('Teacher/Attendance', [
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId ?: null,
            'date' => $dateStr,
            'rows' => $rows,
        ]);
    }

    public function storeExcused(
        ExcusedAttendanceRequest $request,
        RecordExcusedAttendanceAction $action,
        AttendancePolicy $policy,
    ): RedirectResponse {
        $student = Student::query()->with('activeEnrollment.classroom')->findOrFail($request->integer('student_id'));
        abort_unless($policy->manageAssignedTeacherStudent($request->user(), $student), 403);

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
}
