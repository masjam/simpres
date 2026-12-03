<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ParentAuth\IssueStudentActivationCodeAction;
use App\Actions\ParentAuth\ResetParentPinAction;
use App\Enums\UserRole;
use App\Exports\ActivationCodesExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ParentController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        $parentsQuery = User::query()
            ->role(UserRole::Parent->value)
            ->with(['children:id,nis,name', 'children.activeEnrollment.classroom:id,name'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhereHas('children', fn ($c) => $c->where('name', 'like', $search)->orWhere('nis', 'like', $search)));
            })
            ->orderBy('name');

        $parents = $this->paginateWithPerPage($parentsQuery, $request, 15);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $unlinkedQuery = Student::query()
            ->whereDoesntHave('parents')
            ->with('activeEnrollment.classroom:id,name')
            ->orderBy('name');

        $unlinkedStudents = $this->paginateWithPerPage(
            $unlinkedQuery,
            $request,
            15,
            'unlinked_per_page',
            'unlinked_page',
            ['id', 'nis', 'name', 'activation_code_expires_at'],
        );

        return Inertia::render('Admin/Parents/Index', [
            'parents' => $parents,
            'classrooms' => $classrooms,
            'unlinkedStudents' => $unlinkedStudents,
            'filters' => $request->only('search'),
        ]);
    }

    public function resetPin(Request $request, User $parent, ResetParentPinAction $action): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);
        abort_unless($parent->hasRole(UserRole::Parent->value), 404);

        $temporaryPin = $action->execute($parent);

        return back()
            ->with('status', "PIN keluarga {$parent->name} berhasil direset dan kunci dicabut.")
            ->with('issued_pin', [
                'parent_name' => $parent->name,
                'pin' => $temporaryPin,
            ]);
    }

    public function issueActivationCode(Request $request, Student $student, IssueStudentActivationCodeAction $action): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        $issued = $action->execute($student);

        return back()
            ->with('status', "Kode aktivasi untuk {$student->name} berhasil diterbitkan.")
            ->with('issued_activation', [
                'student_name' => $student->name,
                'nis' => $student->nis,
                'code' => $issued['code'],
                'expires_at' => $issued['expires_at'],
            ]);
    }

    public function exportClassroomCodes(Request $request, Classroom $classroom, IssueStudentActivationCodeAction $action): BinaryFileResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        $rows = $action->issueForClassroom($classroom);

        return Excel::download(
            new ActivationCodesExport($rows),
            "kode-aktivasi-kelas-{$classroom->name}.xlsx",
        );
    }
}
