<?php

namespace App\Http\Controllers\Parent;

use App\Actions\ParentAuth\ActivateParentAccountAction;
use App\Actions\ParentAuth\AuthenticateParentWithPinAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ParentAuth\ParentActivateRequest;
use App\Http\Requests\ParentAuth\ParentLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ParentAuthController extends Controller
{
    public function showActivate(): Response
    {
        return Inertia::render('Parent/Activate');
    }

    public function activate(ParentActivateRequest $request, ActivateParentAccountAction $action): RedirectResponse
    {
        $user = $action->execute(
            $request->string('nis')->value(),
            $request->string('birth_date')->value(),
            $request->string('activation_code')->value(),
            $request->string('parent_name')->value(),
            $request->filled('phone') ? $request->string('phone')->value() : null,
            $request->string('pin')->value(),
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('parent.children.index')
            ->with('status', 'Akun keluarga berhasil diaktifkan.');
    }

    public function showLogin(): Response
    {
        return Inertia::render('Parent/Login');
    }

    public function login(ParentLoginRequest $request, AuthenticateParentWithPinAction $action): RedirectResponse
    {
        $user = $action->execute(
            $request->string('nis')->value(),
            $request->string('pin')->value(),
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('parent.children.index'));
    }
}
