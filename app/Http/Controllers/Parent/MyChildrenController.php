<?php

namespace App\Http\Controllers\Parent;

use App\Actions\ParentAuth\LinkAdditionalChildAction;
use App\Actions\Pickup\RequestPickupAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ParentAuth\LinkChildRequest;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyChildrenController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        $children = $request->user()
            ->children()
            ->with(['activeEnrollment.classroom:id,name,grade_level'])
            ->orderBy('name')
            ->get(['students.id', 'students.nis', 'students.name', 'students.nickname', 'students.status']);

        return Inertia::render('Parent/Children/Index', [
            'children' => $children,
        ]);
    }

    public function showLink(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        return Inertia::render('Parent/Children/Link');
    }

    public function link(LinkChildRequest $request, LinkAdditionalChildAction $action): RedirectResponse
    {
        $student = $action->execute(
            $request->user(),
            $request->string('nis')->value(),
            $request->string('birth_date')->value(),
            $request->string('activation_code')->value(),
        );

        return to_route('parent.children.index')
            ->with('status', "{$student->name} berhasil ditautkan ke akun keluarga Anda.");
    }

    public function requestPickup(Request $request, Student $student, RequestPickupAction $action): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        $action->execute($request->user(), $student);

        return back()->with('status', "Panggilan penjemputan untuk {$student->name} telah dikirim.");
    }
}
