<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Teacher\UpsertTeacherAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TeacherRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        $staffRoles = [
            UserRole::Teacher->value,
            UserRole::HomeroomTeacher->value,
            UserRole::PicketTeacher->value,
            UserRole::Counselor->value,
            UserRole::Principal->value,
        ];

        $teachersQuery = User::query()
            ->role($staffRoles)
            ->with(['roles:id,name', 'assignedClassrooms:id,name,grade_level'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $search)->orWhere('email', 'like', $search));
            })
            ->orderBy('name');

        $teachers = $this->paginateWithPerPage($teachersQuery, $request, 15);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name', 'grade_level'])
            : collect();

        $roleOptions = collect($staffRoles)->map(function (string $roleValue): array {
            $enum = UserRole::from($roleValue);

            return ['value' => $enum->value, 'label' => $enum->label()];
        })->values();

        return Inertia::render('Admin/Teachers/Index', [
            'teachers' => $teachers,
            'classrooms' => $classrooms,
            'roleOptions' => $roleOptions,
            'filters' => $request->only('search'),
        ]);
    }

    public function store(TeacherRequest $request, UpsertTeacherAction $action): RedirectResponse
    {
        $action->execute($request->validated());

        return to_route('admin.teachers.index')
            ->with('status', 'Data guru/staf berhasil ditambahkan.');
    }

    public function update(TeacherRequest $request, User $teacher, UpsertTeacherAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $teacher);

        return to_route('admin.teachers.index')
            ->with('status', 'Data guru/staf berhasil diperbarui.');
    }

    public function destroy(Request $request, User $teacher): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        if ($teacher->id === $request->user()?->id) {
            return back()->withErrors(['teacher' => 'Akun Anda sendiri tidak dapat dihapus.']);
        }

        $teacher->update(['is_active' => false]);

        return to_route('admin.teachers.index')
            ->with('status', 'Akun guru/staf dinonaktifkan.');
    }
}
