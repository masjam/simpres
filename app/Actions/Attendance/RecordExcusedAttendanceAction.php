<?php

namespace App\Actions\Attendance;

use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class RecordExcusedAttendanceAction
{
    public function __construct(
        private ResolveScheduleForDateAction $resolveSchedule,
        private SyncCoachingForAttendanceAction $syncCoaching,
    ) {}

    public function execute(
        User $actor,
        Student $student,
        CarbonImmutable $date,
        AttendanceStatus $status,
        string $notes,
        ?UploadedFile $attachment = null,
    ): Attendance {
        $jakartaDate = $date->setTimezone('Asia/Jakarta');
        $dateStr = $jakartaDate->toDateString();

        $attachmentPath = $attachment?->store("attendance-attachments/{$dateStr}", 'local');

        return DB::transaction(function () use ($actor, $student, $jakartaDate, $dateStr, $status, $notes, $attachmentPath): Attendance {
            $lockedStudent = Student::query()
                ->with('activeEnrollment.classroom:id,grade_level')
                ->whereKey($student->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Attendance::query()
                ->where('student_id', $lockedStudent->id)
                ->whereDate('date', $dateStr)
                ->lockForUpdate()
                ->first();

            $classroom = $lockedStudent->activeEnrollment?->classroom;
            $classroomId = $classroom?->id ?? $existing?->classroom_id;

            abort_if($classroomId === null, 422, 'Siswa belum terdaftar pada kelas aktif.');

            $resolved = $this->resolveSchedule->execute($jakartaDate, $classroom?->grade_level);

            $payload = [
                'classroom_id' => $classroomId,
                'status' => $status->value,
                'late_minutes' => 0,
                'counts_toward_attendance' => $resolved['counts_toward_attendance'],
                'is_status_locked' => true,
                'source' => AttendanceSource::Manual->value,
                'notes' => $notes,
                'recorded_by' => $actor->id,
            ];

            if ($attachmentPath !== null) {
                $payload['attachment_path'] = $attachmentPath;
            }

            if ($existing === null) {
                $attendance = Attendance::query()->create(array_merge([
                    'student_id' => $lockedStudent->id,
                    'date' => $dateStr,
                ], $payload));
            } else {
                $existing->update($payload);
                $attendance = $existing->fresh();
            }

            $this->syncCoaching->execute($attendance);

            return $attendance;
        });
    }
}
