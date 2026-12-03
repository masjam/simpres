<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClassroomRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClassroomController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Classroom::class);

        $academicYearId = $request->integer('academic_year_id')
            ?: AcademicYear::query()->where('is_active', true)->value('id');

        $classroomsQuery = Classroom::query()
            ->with(['academicYear:id,name', 'homeroomTeacher:id,name'])
            ->withCount(['enrollments' => fn ($q) => $q->where('is_active', true)])
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('grade_level')
            ->orderBy('name');

        $classrooms = $this->paginateWithPerPage($classroomsQuery, $request, 15);

        $teachers = User::query()
            ->role([UserRole::HomeroomTeacher->value, UserRole::Teacher->value])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Admin/Classrooms/Index', [
            'classrooms' => $classrooms,
            'academicYears' => AcademicYear::query()->orderByDesc('start_date')->get(['id', 'name', 'is_active']),
            'selectedAcademicYearId' => $academicYearId,
            'teachers' => $teachers,
        ]);
    }

    public function store(ClassroomRequest $request): RedirectResponse
    {
        Classroom::query()->create($request->validated());

        return to_route('admin.classrooms.index')
            ->with('status', 'Kelas berhasil ditambahkan.');
    }

    public function update(ClassroomRequest $request, Classroom $classroom): RedirectResponse
    {
        $classroom->update($request->validated());

        return to_route('admin.classrooms.index')
            ->with('status', 'Kelas berhasil diperbarui.');
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $this->authorize('delete', $classroom);

        if ($classroom->enrollments()->where('is_active', true)->exists()) {
            return back()->withErrors(['classroom' => 'Kelas yang masih memiliki siswa aktif tidak dapat dihapus.']);
        }

        $classroom->delete();

        return to_route('admin.classrooms.index')
            ->with('status', 'Kelas berhasil dihapus.');
    }
}
