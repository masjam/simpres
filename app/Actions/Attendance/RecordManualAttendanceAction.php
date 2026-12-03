<?php

namespace App\Actions\Attendance;

use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecordManualAttendanceAction
{
    public function __construct(
        private ResolveScheduleForDateAction $resolveSchedule,
        private SyncCoachingForAttendanceAction $syncCoaching,
    ) {}

    /**
     * @param  array{status: string, check_in_at?: string|null, check_out_at?: string|null, notes: string}  $data
     */
    public function execute(User $actor, Student $student, CarbonImmutable $date, array $data): Attendance
    {
        $jakartaDate = $date->setTimezone('Asia/Jakarta');
        $dateStr = $jakartaDate->toDateString();

        return DB::transaction(function () use ($actor, $student, $jakartaDate, $dateStr, $data): Attendance {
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
            $status = AttendanceStatus::from($data['status']);

            $payload = [
                'classroom_id' => $classroomId,
                'status' => $status->value,
                'counts_toward_attendance' => $resolved['counts_toward_attendance'],
                'is_status_locked' => true,
                'source' => AttendanceSource::Manual->value,
                'notes' => $data['notes'],
                'recorded_by' => $actor->id,
            ];

            if (array_key_exists('check_in_at', $data) && $data['check_in_at'] !== null && $data['check_in_at'] !== '') {
                $checkIn = CarbonImmutable::parse($dateStr.' '.$data['check_in_at'], 'Asia/Jakarta');
                $payload['check_in_at'] = $checkIn;
                $payload['is_check_in_locked'] = true;
                $payload['not_checked_in'] = false;

                if ($status === AttendanceStatus::Late && $resolved['schedule'] !== null) {
                    $onTimeUntil = CarbonImmutable::parse($dateStr.' '.$resolved['schedule']->on_time_until, 'Asia/Jakarta');
                    $payload['late_minutes'] = $checkIn->greaterThan($onTimeUntil)
                        ? (int) $onTimeUntil->diffInMinutes($checkIn)
                        : 0;
                } else {
                    $payload['late_minutes'] = 0;
                }
            } elseif ($status !== AttendanceStatus::Late) {
                $payload['late_minutes'] = 0;
            }

            if (array_key_exists('check_out_at', $data) && $data['check_out_at'] !== null && $data['check_out_at'] !== '') {
                $payload['check_out_at'] = CarbonImmutable::parse($dateStr.' '.$data['check_out_at'], 'Asia/Jakarta');
                $payload['is_check_out_locked'] = true;
                $payload['not_checked_out'] = false;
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
