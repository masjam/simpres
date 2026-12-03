<?php

namespace App\Actions\Student;

use App\Actions\RfidCard\AssignRfidCardAction;
use App\Enums\StudentStatus;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpsertStudentAction
{
    public function __construct(private AssignRfidCardAction $assignRfidCard) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Student $student = null): Student
    {
        return DB::transaction(function () use ($data, $student): Student {
            $classroomId = $data['classroom_id'] ?? null;
            $rfidUid = isset($data['rfid_uid']) ? trim((string) $data['rfid_uid']) : null;
            unset($data['classroom_id'], $data['rfid_uid']);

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

            if ($rfidUid !== null && $rfidUid !== '') {
                $currentActiveUid = $student->activeRfidCard()->value('uid');

                if ($currentActiveUid !== $rfidUid) {
                    try {
                        $this->assignRfidCard->execute($student, $rfidUid);
                    } catch (ValidationException $e) {
                        if (isset($e->errors()['uid'])) {
                            throw ValidationException::withMessages([
                                'rfid_uid' => $e->errors()['uid'],
                            ]);
                        }

                        throw $e;
                    }
                }
            }

            return $student->fresh(['activeEnrollment.classroom', 'activeRfidCard']);
        });
    }
}
