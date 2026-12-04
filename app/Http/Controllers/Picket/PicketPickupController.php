<?php

namespace App\Http\Controllers\Picket;

use App\Actions\Pickup\CancelPickupAction;
use App\Actions\Pickup\ConfirmPickupAction;
use App\Enums\PickupStatus;
use App\Http\Controllers\Controller;
use App\Models\PickupRequest;
use App\Policies\AttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PicketPickupController extends Controller
{
    public function index(Request $request, AttendancePolicy $policy): Response
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $pickupsQuery = PickupRequest::query()
            ->with([
                'student:id,nis,name,nickname',
                'student.activeEnrollment.classroom:id,name',
                'parent:id,name,phone',
                'confirmer:id,name',
            ])
            ->whereDate('requested_at', $today)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByRaw("CASE WHEN status IN ('waiting', 'called') THEN 0 ELSE 1 END ASC")
            ->orderBy('requested_at');

        $pickups = $this->paginateWithPerPage($pickupsQuery, $request, 15)
            ->through(fn (PickupRequest $p): array => [
                'id' => $p->id,
                'student_name' => $p->student?->name,
                'nickname' => $p->student?->nickname,
                'nis' => $p->student?->nis,
                'classroom_name' => $p->student?->activeEnrollment?->classroom?->name,
                'parent_name' => $p->parent?->name,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'requested_at' => $p->requested_at->setTimezone('Asia/Jakarta')->format('H:i'),
                'picked_up_at' => $p->picked_up_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                'confirmer_name' => $p->confirmer?->name,
            ]);

        return Inertia::render('Picket/Pickups', [
            'today' => $today,
            'pickups' => $pickups,
            'statusOptions' => collect(PickupStatus::cases())->map(fn (PickupStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
            'filters' => $request->only('status'),
        ]);
    }

    public function confirm(Request $request, PickupRequest $pickup, ConfirmPickupAction $action, AttendancePolicy $policy): RedirectResponse
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $action->execute($request->user(), $pickup);

        return back()->with('status', 'Penjemputan siswa berhasil dikonfirmasi.');
    }

    public function cancel(Request $request, PickupRequest $pickup, CancelPickupAction $action, AttendancePolicy $policy): RedirectResponse
    {
        abort_unless($policy->managePicket($request->user()), 403);

        $action->execute($request->user(), $pickup);

        return back()->with('status', 'Permintaan penjemputan dibatalkan.');
    }
}
