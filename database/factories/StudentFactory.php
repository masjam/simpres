<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    public function definition(): array
    {
        $firstName = fake()->firstName();

        return [
            'nis' => str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'nisn' => (string) fake()->unique()->numerify('00########'),
            'name' => $firstName.' '.fake()->lastName(),
            'nickname' => $firstName,
            'pronunciation_name' => $firstName,
            'birth_date' => fake()->dateTimeBetween('-12 years', '-6 years')->format('Y-m-d'),
            'gender' => fake()->randomElement([Gender::Male->value, Gender::Female->value]),
            'photo_path' => null,
            'activation_code_hash' => null,
            'activation_code_expires_at' => null,
            'status' => StudentStatus::Active->value,
        ];
    }
}
