<?php

namespace App\Actions\Kiosk;

use App\Models\KioskDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PairKioskDeviceAction
{
    /**
     * Pair a kiosk device using a one-time pairing code and issue a device token.
     *
     * @return array{device: KioskDevice, token: string}
     */
    public function execute(string $pairingCode): array
    {
        $normalized = Str::upper(trim($pairingCode));
        $hash = hash('sha256', $normalized);

        return DB::transaction(function () use ($hash): array {
            $device = KioskDevice::query()
                ->where('pairing_code_hash', $hash)
                ->where('is_active', true)
                ->whereNull('revoked_at')
                ->where('pairing_code_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($device === null) {
                throw ValidationException::withMessages([
                    'pairing_code' => 'Kode pemasangan tidak valid atau sudah kedaluwarsa.',
                ]);
            }

            $plainToken = Str::random(64);

            $device->update([
                'token_hash' => hash('sha256', $plainToken),
                'pairing_code_hash' => null,
                'pairing_code_expires_at' => null,
                'last_seen_at' => now(),
            ]);

            return [
                'device' => $device->fresh(),
                'token' => $plainToken,
            ];
        });
    }
}
