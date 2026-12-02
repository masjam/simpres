<?php

namespace Database\Factories;

use App\Enums\TapResult;
use App\Models\KioskDevice;
use App\Models\Student;
use App\Models\TapLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TapLog>
 */
class TapLogFactory extends Factory
{
    public function definition(): array
    {
        $tappedAt = now()->setTime(7, 0);

        return [
            'uuid' => (string) Str::uuid(),
            'student_id' => Student::factory(),
            'uid' => str_pad((string) fake()->numberBetween(1, 9999999999), 10, '0', STR_PAD_LEFT),
            'tapped_at' => $tappedAt,
            'received_at' => $tappedAt,
            'clock_offset_seconds' => 0,
            'is_suspicious_time' => false,
            'kiosk_device_id' => KioskDevice::factory(),
            'photo_path' => null,
            'result' => TapResult::AcceptedIn->value,
        ];
    }
}
