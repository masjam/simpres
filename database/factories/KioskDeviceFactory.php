<?php

namespace Database\Factories;

use App\Models\KioskDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KioskDevice>
 */
class KioskDeviceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Kiosk '.fake()->unique()->numberBetween(1, 50),
            'location' => 'Gerbang Utama',
            'token_hash' => hash('sha256', fake()->uuid()),
            'pairing_code_hash' => null,
            'pairing_code_expires_at' => null,
            'is_active' => true,
            'last_seen_at' => null,
            'revoked_at' => null,
        ];
    }
}
