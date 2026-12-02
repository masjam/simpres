<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    /**
     * Redirect Admin users who have not enabled 2FA to the security settings page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && $user->hasRole(UserRole::Admin->value)
            && ! $user->hasEnabledTwoFactorAuthentication()
            && ! $request->routeIs(
                'security.edit',
                'two-factor.*',
                'user-password.*',
                'password.confirm',
                'password.confirmation',
                'logout',
            )
        ) {
            return redirect()
                ->route('security.edit')
                ->with('status', 'Admin wajib mengaktifkan autentikasi dua faktor (2FA) dan menyimpan kode pemulihan terlebih dahulu.');
        }

        return $next($request);
    }
}
