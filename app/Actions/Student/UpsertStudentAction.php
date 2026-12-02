<?php

namespace App\Actions\Student;

use App\Enums\StudentStatus;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;

class UpsertStudentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Student $student = null): Student
    {
        return DB::transaction(function () use ($data, $student): Student {
            $classroomId = $data['classroom_id'] ?? null;
            unset($data['classroom_id']);

            if ($student === null) {
                $data['status'] ??= StudentStatus::Active->value;
                $student = Student::query()->create($data);
            } else {
                $student->update($data);
            }

            if ($classroomId !== null) {
                $classroom = Classroom::query()->findOrFail($classroomId);

                StudentEnrollment::query()
                    ->where('student_id', $student->id)
                    ->where('academic_year_id', '!=', $classroom->academic_year_id)
                    ->update(['is_active' => false]);

                StudentEnrollment::query()->updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => $classroom->academic_year_id,
                    ],
                    [
                        'classroom_id' => $classroom->id,
                        'is_active' => true,
                    ],
                );
            }

            return $student->fresh(['activeEnrollment.classroom']);
        });
    }
}
