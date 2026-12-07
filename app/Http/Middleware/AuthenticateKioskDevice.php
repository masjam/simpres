<?php

namespace App\Http\Middleware;

use App\Models\KioskDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateKioskDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Kiosk-Token') ?: $request->cookie('kiosk_device_token');

        if (! is_string($token) || $token === '') {
            return $this->unauthenticatedResponse($request);
        }

        $device = KioskDevice::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->whereNull('revoked_at')
            ->first();

        if ($device === null) {
            return $this->unauthenticatedResponse($request);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        $request->attributes->set('kiosk_device', $device);

        return $next($request);
    }

    private function unauthenticatedResponse(Request $request): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'Perangkat kiosk tidak terotorisasi.'], 401);
        }

        return redirect()->route('kiosk.pair');
    }
}
