<?php

namespace Database\Factories;

use App\Enums\RfidCardStatus;
use App\Models\RfidCard;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RfidCard>
 */
class RfidCardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uid' => str_pad((string) fake()->unique()->numberBetween(1, 9999999999), 10, '0', STR_PAD_LEFT),
            'student_id' => Student::factory(),
            'status' => RfidCardStatus::Active->value,
            'issued_at' => now(),
            'deactivated_at' => null,
        ];
    }
}
