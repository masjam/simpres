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

    $this->withCookie('kiosk_device_token', $token)
        ->get(route('kiosk.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Kiosk/Standby')
            ->where('device.id', $device->id)
            ->where('device.name', 'Kiosk Gerbang Utama')
            ->where('isLocalEnv', app()->isLocal()));
});
