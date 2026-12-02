<?php

namespace App\Actions\Student;

use App\Enums\StudentStatus;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;

class PromoteStudentsAction
{
    /**
     * Promote selected students to a target classroom or graduate them in bulk.
     *
     * @param  array<int, int>  $studentIds
     */
    public function execute(array $studentIds, ?int $targetClassroomId, bool $graduate = false): int
    {
        return DB::transaction(function () use ($studentIds, $targetClassroomId, $graduate): int {
            if ($studentIds === []) {
                return 0;
            }

            if ($graduate) {
                StudentEnrollment::query()
                    ->whereIn('student_id', $studentIds)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                return Student::query()
                    ->whereIn('id', $studentIds)
                    ->update(['status' => StudentStatus::Graduated->value]);
            }

            $targetClassroom = Classroom::query()->findOrFail($targetClassroomId);

            StudentEnrollment::query()
                ->whereIn('student_id', $studentIds)
                ->where('academic_year_id', '!=', $targetClassroom->academic_year_id)
                ->update(['is_active' => false]);

            $count = 0;
            foreach ($studentIds as $studentId) {
                StudentEnrollment::query()->updateOrCreate(
                    [
                        'student_id' => $studentId,
                        'academic_year_id' => $targetClassroom->academic_year_id,
                    ],
                    [
                        'classroom_id' => $targetClassroom->id,
                        'is_active' => true,
                    ],
                );
                $count++;
            }

            return $count;
        });
    }
}
