<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RfidCard\AssignRfidCardAction;
use App\Actions\RfidCard\UpdateRfidCardStatusAction;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RfidCardAssignRequest;
use App\Http\Requests\Admin\RfidCardStatusRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\RfidCard;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RfidCardController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', RfidCard::class);

        $cardsQuery = RfidCard::query()
            ->with(['student:id,nis,name', 'student.activeEnrollment.classroom:id,name'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub
                    ->where('uid', 'like', $search)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $search)->orWhere('nis', 'like', $search)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('id');

        $cards = $this->paginateWithPerPage($cardsQuery, $request, 15);

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->orderBy('name')
            ->get(['id', 'nis', 'name']);

        return Inertia::render('Admin/RfidCards/Index', [
            'cards' => $cards,
            'students' => $students,
            'statusOptions' => collect(RfidCardStatus::cases())->map(fn (RfidCardStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(RfidCardAssignRequest $request, AssignRfidCardAction $action): RedirectResponse
    {
        $student = Student::query()->findOrFail($request->integer('student_id'));
        $action->execute($student, $request->string('uid')->value());

        return to_route('admin.rfid-cards.index')
            ->with('status', "Kartu RFID berhasil didaftarkan untuk {$student->name}.");
    }

    public function updateStatus(RfidCardStatusRequest $request, RfidCard $rfidCard, UpdateRfidCardStatusAction $action): RedirectResponse
    {
        $status = RfidCardStatus::from($request->string('status')->value());
        $action->execute($rfidCard, $status);

        return back()->with('status', 'Status kartu RFID berhasil diperbarui.');
    }

    public function destroy(RfidCard $rfidCard): RedirectResponse
    {
        $this->authorize('delete', $rfidCard);

        $rfidCard->delete();

        return back()->with('status', 'Kartu RFID berhasil dihapus.');
    }

    public function bulkIndex(Request $request): Response
    {
        $this->authorize('create', RfidCard::class);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $classrooms = $activeYearId
            ? Classroom::query()
                ->where('academic_year_id', $activeYearId)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name', 'grade_level'])
            : collect();

        $classroomId = $request->integer('classroom_id') ?: ($classrooms->first()?->id ?? 0);

        $students = $classroomId > 0
            ? Student::query()
                ->where('status', StudentStatus::Active->value)
                ->whereHas('activeEnrollment', fn ($q) => $q->where('classroom_id', $classroomId))
                ->with(['activeRfidCard:id,student_id,uid,status'])
                ->orderBy('name')
                ->get(['id', 'nis', 'name'])
            : collect();

        return Inertia::render('Admin/RfidCards/BulkRegister', [
            'classrooms' => $classrooms,
            'selectedClassroomId' => $classroomId ?: null,
            'students' => $students,
        ]);
    }

    public function bulkStore(RfidCardAssignRequest $request, AssignRfidCardAction $action): RedirectResponse
    {
        $student = Student::query()->findOrFail($request->integer('student_id'));
        $action->execute($student, $request->string('uid')->value());

        return back()->with('status', "Kartu {$request->string('uid')} ditautkan ke {$student->name}.");
    }
}
