<?php

namespace App\Http\Controllers\Counseling;

use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Counseling\CounselingNoteRequest;
use App\Models\Coaching;
use App\Models\CounselingNote;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CounselingController extends Controller
{
    public function lateStudents(Request $request): Response
    {
        abort_unless($request->user()?->hasAnyRole([UserRole::Admin->value, UserRole::Counselor->value]), 403);

        $studentsQuery = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->whereHas('attendances', fn ($q) => $q
                ->where('status', AttendanceStatus::Late->value)
                ->where('counts_toward_attendance', true))
            ->with(['activeEnrollment.classroom:id,name'])
            ->withCount([
                'attendances as late_count' => fn ($q) => $q
                    ->where('status', AttendanceStatus::Late->value)
                    ->where('counts_toward_attendance', true),
                'counselingNotes as notes_count',
            ])
            ->withSum([
                'attendances as total_late_minutes' => fn ($q) => $q
                    ->where('status', AttendanceStatus::Late->value)
                    ->where('counts_toward_attendance', true),
            ], 'late_minutes')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $search)->orWhere('nis', 'like', $search));
            })
            ->orderByDesc('late_count')
            ->orderByDesc('total_late_minutes');

        $students = $this->paginateWithPerPage($studentsQuery, $request, 15);

        return Inertia::render('Counseling/LateStudents', [
            'students' => $students,
            'filters' => $request->only('search'),
        ]);
    }

    public function coachings(Request $request): Response
    {
        abort_unless($request->user()?->hasAnyRole([UserRole::Admin->value, UserRole::Counselor->value]), 403);

        $coachingsQuery = Coaching::query()
            ->with([
                'student:id,nis,name',
                'student.activeEnrollment.classroom:id,name',
                'coachingType:id,name',
                'handler:id,name',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->whereHas('student', fn ($s) => $s->where('name', 'like', $search)->orWhere('nis', 'like', $search));
            })
            ->orderByDesc('scheduled_date')
            ->latest('id');

        $coachings = $this->paginateWithPerPage($coachingsQuery, $request, 15)
            ->through(fn (Coaching $c): array => [
                'id' => $c->id,
                'student_id' => $c->student_id,
                'nis' => $c->student?->nis,
                'student_name' => $c->student?->name,
                'classroom_name' => $c->student?->activeEnrollment?->classroom?->name,
                'coaching_type_name' => $c->coachingType?->name,
                'scheduled_date' => $c->scheduled_date->format('Y-m-d'),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'notes' => $c->notes,
                'handler_name' => $c->handler?->name,
            ]);

        $recentNotes = CounselingNote::query()
            ->with(['student:id,nis,name', 'counselor:id,name'])
            ->latest('followed_up_at')
            ->limit(20)
            ->get()
            ->map(fn (CounselingNote $n): array => [
                'id' => $n->id,
                'student_name' => $n->student?->name,
                'nis' => $n->student?->nis,
                'counselor_name' => $n->counselor?->name,
                'note' => $n->note,
                'followed_up_at' => $n->followed_up_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Counseling/Coachings', [
            'coachings' => $coachings,
            'recentNotes' => $recentNotes,
            'statusOptions' => collect(CoachingStatus::cases())->map(fn (CoachingStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function storeNote(CounselingNoteRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        CounselingNote::query()->create([
            'student_id' => $validated['student_id'],
            'coaching_id' => $validated['coaching_id'] ?? null,
            'counselor_id' => $request->user()->id,
            'note' => $validated['note'],
            'followed_up_at' => ! empty($validated['followed_up_at'])
                ? CarbonImmutable::parse((string) $validated['followed_up_at'], 'Asia/Jakarta')
                : now(),
        ]);

        return back()->with('status', 'Catatan tindak lanjut BK berhasil disimpan.');
    }
}
