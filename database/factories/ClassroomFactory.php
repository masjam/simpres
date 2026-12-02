<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Classroom>
 */
class ClassroomFactory extends Factory
{
    public function definition(): array
    {
        $grade = fake()->numberBetween(1, 6);

        return [
            'academic_year_id' => AcademicYear::factory(),
            'grade_level' => $grade,
            'name' => $grade.fake()->randomElement(['A', 'B', 'C', 'D']).fake()->unique()->numberBetween(1, 99),
            'homeroom_teacher_id' => null,
        ];
    }
}
