<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Kiosk\IssueKioskPairingCodeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KioskDeviceRequest;
use App\Models\KioskDevice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KioskDeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', KioskDevice::class);

        $query = KioskDevice::query()->orderByDesc('id');

        $devices = $this->paginateWithPerPage($query, $request, 15)
            ->through(fn (KioskDevice $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'location' => $d->location,
                'is_active' => $d->is_active,
                'is_paired' => $d->token_hash !== null,
                'pairing_code_expires_at' => $d->pairing_code_expires_at?->toIso8601String(),
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'revoked_at' => $d->revoked_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/KioskDevices/Index', [
            'devices' => $devices,
        ]);
    }

    public function store(KioskDeviceRequest $request, IssueKioskPairingCodeAction $action): RedirectResponse
    {
        $device = KioskDevice::query()->create($request->validated());
        $issued = $action->execute($device);

        return to_route('admin.kiosk-devices.index')
            ->with('status', "Perangkat '{$device->name}' ditambahkan.")
            ->with('issued_pairing', [
                'device_name' => $device->name,
                'pairing_code' => $issued['pairing_code'],
            ]);
    }

    public function regenerateToken(KioskDevice $kioskDevice, IssueKioskPairingCodeAction $action): RedirectResponse
    {
        $this->authorize('update', $kioskDevice);

        $kioskDevice->update(['token_hash' => null]);
        $issued = $action->execute($kioskDevice);

        return to_route('admin.kiosk-devices.index')
            ->with('status', "Kode pemasangan baru untuk '{$kioskDevice->name}' telah diterbitkan.")
            ->with('issued_pairing', [
                'device_name' => $kioskDevice->name,
                'pairing_code' => $issued['pairing_code'],
            ]);
    }

    public function revoke(KioskDevice $kioskDevice): RedirectResponse
    {
        $this->authorize('update', $kioskDevice);

        $kioskDevice->update([
            'is_active' => false,
            'token_hash' => null,
            'pairing_code_hash' => null,
            'pairing_code_expires_at' => null,
            'revoked_at' => now(),
        ]);

        return to_route('admin.kiosk-devices.index')
            ->with('status', "Akses perangkat '{$kioskDevice->name}' telah dicabut.");
    }

    public function destroy(KioskDevice $kioskDevice): RedirectResponse
    {
        $this->authorize('delete', $kioskDevice);

        $kioskDevice->delete();

        return to_route('admin.kiosk-devices.index')
            ->with('status', 'Perangkat kiosk berhasil dihapus.');
    }
}
