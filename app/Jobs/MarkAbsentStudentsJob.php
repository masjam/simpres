<?php

namespace App\Jobs;

use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class MarkAbsentStudentsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $targetTimestamp = null) {}

    public function handle(ResolveScheduleForDateAction $resolveSchedule): int
    {
        $now = $this->targetTimestamp !== null
            ? CarbonImmutable::parse($this->targetTimestamp)->setTimezone('Asia/Jakarta')
            : CarbonImmutable::now('Asia/Jakarta');

        $dateStr = $now->toDateString();
        $markedCount = 0;

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->whereHas('activeEnrollment.classroom')
            ->whereDoesntHave('attendances', fn ($q) => $q->whereDate('date', $dateStr))
            ->with('activeEnrollment.classroom:id,grade_level')
            ->get(['id', 'status']);

        foreach ($students as $student) {
            $classroom = $student->activeEnrollment?->classroom;
            if ($classroom === null) {
                continue;
            }

            $resolved = $resolveSchedule->execute($now, $classroom->grade_level);
            if (! $resolved['counts_toward_attendance'] || $resolved['schedule'] === null) {
                continue;
            }

            $absentThreshold = CarbonImmutable::parse(
                $dateStr.' '.$resolved['schedule']->check_out_end,
                'Asia/Jakarta',
            )->addMinutes(120);

            if ($now->lessThan($absentThreshold)) {
                continue;
            }

            $created = DB::transaction(function () use ($student, $classroom, $dateStr): bool {
                Student::query()->whereKey($student->id)->lockForUpdate()->first();

                $alreadyExists = Attendance::query()
                    ->where('student_id', $student->id)
                    ->whereDate('date', $dateStr)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyExists) {
                    return false;
                }

                Attendance::query()->create([
                    'student_id' => $student->id,
                    'classroom_id' => $classroom->id,
                    'date' => $dateStr,
                    'status' => AttendanceStatus::Absent->value,
                    'counts_toward_attendance' => true,
                    'source' => AttendanceSource::Job->value,
                ]);

                return true;
            });

            if ($created) {
                $markedCount++;
            }
        }

        return $markedCount;
    }
}
