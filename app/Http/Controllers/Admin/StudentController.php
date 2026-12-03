<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Student\PromoteStudentsAction;
use App\Actions\Student\UpsertStudentAction;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentPromoteRequest;
use App\Http\Requests\Admin\StudentRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $studentsQuery = Student::query()
            ->with([
                'activeEnrollment.classroom:id,name,grade_level',
                'activeRfidCard:id,student_id,uid,status',
            ])
            ->withCount('parents')
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $search)
                    ->orWhere('nis', 'like', $search)
                    ->orWhere('nisn', 'like', $search)
                    ->orWhereHas('activeRfidCard', fn ($r) => $r->where('uid', 'like', $search)));
            })
            ->when($request->filled('classroom_id'), function ($q) use ($request) {
                $q->whereHas('activeEnrollment', fn ($e) => $e->where('classroom_id', $request->integer('classroom_id')));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('name');

        $students = $this->paginateWithPerPage($studentsQuery, $request, 15);

        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name', 'grade_level'])
            : collect();

        return Inertia::render('Admin/Students/Index', [
            'students' => $students,
            'classrooms' => $classrooms,
            'statusOptions' => collect(StudentStatus::cases())->map(fn (StudentStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'rfidStatusOptions' => collect(RfidCardStatus::cases())->map(fn (RfidCardStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'filters' => $request->only(['search', 'classroom_id', 'status']),
        ]);
    }

    public function store(StudentRequest $request, UpsertStudentAction $action): RedirectResponse
    {
        $action->execute($request->validated());

        return to_route('admin.students.index')
            ->with('status', 'Data siswa berhasil ditambahkan.');
    }

    public function update(StudentRequest $request, Student $student, UpsertStudentAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $student);

        return to_route('admin.students.index')
            ->with('status', 'Data siswa berhasil diperbarui.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        $this->authorize('delete', $student);

        $student->delete();

        return to_route('admin.students.index')
            ->with('status', 'Data siswa berhasil dihapus.');
    }

    public function promoteIndex(Request $request): Response
    {
        $this->authorize('update', Student::class);

        $sourceClassroomId = $request->integer('source_classroom_id');

        $students = $sourceClassroomId > 0
            ? Student::query()
                ->where('status', StudentStatus::Active->value)
                ->whereHas('activeEnrollment', fn ($q) => $q->where('classroom_id', $sourceClassroomId))
                ->orderBy('name')
                ->get(['id', 'nis', 'name', 'gender'])
            : collect();

        $classrooms = Classroom::query()
            ->with('academicYear:id,name,is_active')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'academic_year_id', 'grade_level', 'name']);

        return Inertia::render('Admin/Students/Promote', [
            'classrooms' => $classrooms,
            'students' => $students,
            'sourceClassroomId' => $sourceClassroomId ?: null,
        ]);
    }

    public function promote(StudentPromoteRequest $request, PromoteStudentsAction $action): RedirectResponse
    {
        $validated = $request->validated();

        $count = $action->execute(
            $validated['student_ids'],
            $validated['target_classroom_id'] ?? null,
            (bool) $validated['graduate'],
        );

        $message = $validated['graduate']
            ? "{$count} siswa berhasil diluluskan."
            : "{$count} siswa berhasil dinaikkan kelasnya.";

        return to_route('admin.students.promote.index')->with('status', $message);
    }
}
