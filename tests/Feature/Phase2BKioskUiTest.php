<?php

use App\Models\KioskDevice;
use Illuminate\Support\Str;

test('paired kiosk renders Kiosk/Standby with device info and isLocalEnv flag', function () {
    $token = Str::random(40);
    $device = KioskDevice::query()->create([
        'name' => 'Kiosk Gerbang Utama',
        'location' => 'Gerbang Depan',
        'token_hash' => hash('sha256', $token),
        'is_active' => true,
    ]);

    $this->withUnencryptedCookie('kiosk_device_token', $token)
        ->get(route('kiosk.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Kiosk/Standby')
            ->where('device.id', $device->id)
            ->where('device.name', 'Kiosk Gerbang Utama')
            ->where('isLocalEnv', app()->isLocal()));
});

test('cookie issued by kiosk.pair.store authenticates both web /kiosk and /api/kiosk/bootstrap', function () {
    KioskDevice::query()->create([
        'name' => 'Kiosk Pairing Cookie Test',
        'location' => 'Lobi',
        'token_hash' => hash('sha256', 'initial'),
        'pairing_code_hash' => hash('sha256', 'PAIR1234'),
        'pairing_code_expires_at' => now()->addMinutes(15),
        'is_active' => true,
    ]);

    $pairResponse = $this->post(route('kiosk.pair.store'), [
        'pairing_code' => 'PAIR1234',
    ])->assertRedirect(route('kiosk.index'));

    $cookie = collect($pairResponse->headers->getCookies())
        ->first(fn ($c) => $c->getName() === 'kiosk_device_token');

    expect($cookie)->not->toBeNull();

    $this->withUnencryptedCookie('kiosk_device_token', $cookie->getValue())
        ->get(route('kiosk.index'))
        ->assertOk();

    $this->withCredentials()
        ->withUnencryptedCookie('kiosk_device_token', $cookie->getValue())
        ->getJson('/api/kiosk/bootstrap')
        ->assertOk();
});
