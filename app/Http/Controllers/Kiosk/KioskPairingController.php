<?php

namespace App\Http\Controllers\Kiosk;

use App\Actions\Kiosk\PairKioskDeviceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kiosk\PairKioskRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KioskPairingController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Kiosk/Pair');
    }

    public function store(PairKioskRequest $request, PairKioskDeviceAction $action): RedirectResponse
    {
        $result = $action->execute($request->string('pairing_code')->value());

        return redirect()
            ->route('kiosk.index')
            ->withCookie(cookie(
                name: 'kiosk_device_token',
                value: $result['token'],
                minutes: 60 * 24 * 365,
                path: '/',
                secure: $request->isSecure(),
                httpOnly: true,
                sameSite: 'lax',
            ));
    }

    public function index(Request $request): Response
    {
        $device = $request->attributes->get('kiosk_device');

        return Inertia::render('Kiosk/Standby', [
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'location' => $device->location,
            ],
            'isLocalEnv' => app()->isLocal(),
        ]);
    }
}
