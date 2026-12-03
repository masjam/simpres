<?php

namespace App\Http\Controllers\Picket;

use App\Enums\CoachingStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Picket\PicketCoachingRequest;
use App\Http\Requests\Picket\PicketCoachingUpdateRequest;
use App\Models\Coaching;
use App\Models\CoachingType;
use App\Models\Student;
use App\Policies\AttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PicketCoachingController extends Controller
{
    public function index(Request $request, AttendancePolicy $policy): Response
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $dateStr = $request->string('date')->trim()->value() ?: CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $coachingsQuery = Coaching::query()
            ->with([
                'student:id,nis,name',
                'student.activeEnrollment.classroom:id,name',
                'coachingType:id,name',
                'handler:id,name',
            ])
            ->when($request->filled('date'), fn ($q) => $q->whereDate('scheduled_date', $dateStr))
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
                'completed_at' => $c->completed_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Picket/Coachings', [
            'coachings' => $coachings,
            'today' => $dateStr,
            'coachingTypes' => CoachingType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'students' => Student::query()
                ->where('status', StudentStatus::Active->value)
                ->with('activeEnrollment.classroom:id,name')
                ->orderBy('name')
                ->get(['id', 'nis', 'name'])
                ->map(fn (Student $s): array => [
                    'id' => $s->id,
                    'nis' => $s->nis,
                    'name' => $s->name,
                    'classroom_name' => $s->activeEnrollment?->classroom?->name,
                ]),
            'statusOptions' => collect(CoachingStatus::cases())->map(fn (CoachingStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'filters' => $request->only(['search', 'status', 'date']),
        ]);
    }

    public function store(PicketCoachingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Coaching::query()->create([
            'student_id' => $validated['student_id'],
            'attendance_id' => null,
            'coaching_type_id' => $validated['coaching_type_id'],
            'scheduled_date' => $validated['scheduled_date'],
            'status' => CoachingStatus::Pending->value,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('status', 'Pembinaan manual berhasil ditambahkan.');
    }

    public function update(PicketCoachingUpdateRequest $request, Coaching $coaching): RedirectResponse
    {
        $status = CoachingStatus::from($request->string('status')->value());

        $coaching->update([
            'status' => $status->value,
            'notes' => $request->string('notes')->value() ?: null,
            'handled_by' => $request->user()->id,
            'completed_at' => $status === CoachingStatus::Completed ? now() : null,
        ]);

        return back()->with('status', 'Status pembinaan berhasil diperbarui.');
    }
}
