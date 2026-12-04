<?php

namespace Database\Factories;

use App\Enums\PickupStatus;
use App\Models\PickupRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PickupRequest> */
class PickupRequestFactory extends Factory
{
    protected $model = PickupRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'parent_id' => User::factory(),
            'status' => PickupStatus::Waiting->value,
            'requested_at' => now('Asia/Jakarta'),
            'called_at' => null,
            'picked_up_at' => null,
            'confirmed_by' => null,
        ];
    }
}
