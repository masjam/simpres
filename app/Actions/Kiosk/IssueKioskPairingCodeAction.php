<?php

namespace App\Actions\Kiosk;

use App\Models\KioskDevice;
use Illuminate\Support\Str;

class IssueKioskPairingCodeAction
{
    /**
     * Create or regenerate a one-time pairing code for a kiosk device.
     *
     * @return array{device: KioskDevice, pairing_code: string}
     */
    public function execute(KioskDevice $device): array
    {
        $pairingCode = Str::upper(Str::random(8));

        $device->update([
            'pairing_code_hash' => hash('sha256', $pairingCode),
            'pairing_code_expires_at' => now()->addHours(24),
            'is_active' => true,
            'revoked_at' => null,
        ]);

        return [
            'device' => $device->fresh(),
            'pairing_code' => $pairingCode,
        ];
    }
}
