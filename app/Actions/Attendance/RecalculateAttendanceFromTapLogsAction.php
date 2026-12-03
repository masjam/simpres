<?php

namespace App\Actions\Attendance;

use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\TapResult;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\TapLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecalculateAttendanceFromTapLogsAction
{
    public function __construct(
        private ResolveScheduleForDateAction $resolveSchedule,
        private SyncCoachingForAttendanceAction $syncCoaching,
    ) {}

    /**
     * Recalculate a student's daily attendance from chronological tap logs with row locking.
     */
    public function execute(Student $student, CarbonImmutable $date): ?Attendance
    {
        $jakartaDate = $date->setTimezone('Asia/Jakarta');
        $dateStr = $jakartaDate->toDateString();

        return DB::transaction(function () use ($student, $jakartaDate, $dateStr): ?Attendance {
            $lockedStudent = Student::query()
                ->with('activeEnrollment.classroom:id,grade_level')
                ->whereKey($student->id)
                ->lockForUpdate()
                ->firstOrFail();

            $attendance = Attendance::query()
                ->where('student_id', $lockedStudent->id)
                ->whereDate('date', $dateStr)
                ->lockForUpdate()
                ->first();

            if ($attendance !== null && in_array($attendance->status, [AttendanceStatus::Sick, AttendanceStatus::Excused], true)) {
                return $attendance;
            }

            $taps = TapLog::query()
                ->where('student_id', $lockedStudent->id)
                ->whereBetween('tapped_at', [$jakartaDate->startOfDay(), $jakartaDate->endOfDay()])
                ->whereIn('result', [
                    TapResult::AcceptedIn->value,
                    TapResult::AcceptedOut->value,
                    TapResult::IgnoredDoubleTap->value,
                    TapResult::HolidayActivity->value,
                ])
                ->orderBy('tapped_at')
                ->orderBy('id')
                ->get();

            if ($taps->isEmpty()) {
                return $attendance;
            }

            $classroom = $lockedStudent->activeEnrollment?->classroom;
            $classroomId = $classroom?->id ?? $attendance?->classroom_id;

            if ($classroomId === null) {
                return $attendance;
            }

            $gradeLevel = $classroom?->grade_level;
            $resolved = $this->resolveSchedule->execute($jakartaDate, $gradeLevel);
            $schedule = $resolved['schedule'];
            $countsTowardAttendance = $resolved['counts_toward_attendance'];

            $firstTap = $taps->first();
            $doubleTapSeconds = (int) config('kiosk.double_tap_minutes', 30) * 60;
            $lastOutTap = $taps
                ->filter(fn (TapLog $tap): bool => $tap->id !== $firstTap->id
                    && ($tap->tapped_at->getTimestamp() - $firstTap->tapped_at->getTimestamp()) >= $doubleTapSeconds)
                ->last();

            $statusLocked = $attendance?->is_status_locked ?? false;
            $checkInLocked = $attendance?->is_check_in_locked ?? false;
            $checkOutLocked = $attendance?->is_check_out_locked ?? false;

            $payload = [
                'classroom_id' => $classroomId,
                'counts_toward_attendance' => $countsTowardAttendance,
            ];

            if ($schedule === null) {
                if (! $statusLocked) {
                    $payload['status'] = AttendanceStatus::Present->value;
                    $payload['late_minutes'] = 0;
                    $payload['source'] = AttendanceSource::Kiosk->value;
                }

                if (! $checkInLocked) {
                    $payload['check_in_at'] = $firstTap->tapped_at;
                    $payload['check_in_photo_path'] = $firstTap->photo_path;
                    $payload['not_checked_in'] = false;
                }

                if (! $checkOutLocked) {
                    $payload['check_out_at'] = $lastOutTap?->tapped_at;
                    $payload['check_out_photo_path'] = $lastOutTap?->photo_path;
                    $payload['not_checked_out'] = $lastOutTap === null;
                    $payload['early_leave'] = false;
                    $payload['early_leave_status'] = null;
                }
            } else {
                $onTimeUntil = CarbonImmutable::parse($dateStr.' '.$schedule->on_time_until, 'Asia/Jakarta');
                $lateDeadline = $onTimeUntil->addMinutes((int) $schedule->late_tolerance_minutes);
                $checkOutStart = CarbonImmutable::parse($dateStr.' '.$schedule->check_out_start, 'Asia/Jakarta');

                if ($countsTowardAttendance && $firstTap->tapped_at->greaterThanOrEqualTo($checkOutStart)) {
                    $effectiveOutTap = $lastOutTap ?? $firstTap;

                    if (! $statusLocked) {
                        $payload['status'] = AttendanceStatus::Present->value;
                        $payload['late_minutes'] = 0;
                        $payload['source'] = AttendanceSource::Kiosk->value;
                    }

                    if (! $checkInLocked) {
                        $payload['check_in_at'] = null;
                        $payload['check_in_photo_path'] = null;
                        $payload['not_checked_in'] = true;

                        if (! in_array($attendance?->not_checked_in_status, [ConfirmationStatus::Confirmed, ConfirmationStatus::Rejected], true)) {
                            $payload['not_checked_in_status'] = ConfirmationStatus::Pending->value;
                        }
                    }

                    if (! $checkOutLocked) {
                        $payload['check_out_at'] = $effectiveOutTap->tapped_at;
                        $payload['check_out_photo_path'] = $effectiveOutTap->photo_path;
                        $payload['not_checked_out'] = false;
                        $payload['early_leave'] = false;
                        $payload['early_leave_status'] = null;
                    }
                } else {
                    if (! $checkInLocked) {
                        $payload['check_in_at'] = $firstTap->tapped_at;
                        $payload['check_in_photo_path'] = $firstTap->photo_path;
                        $payload['not_checked_in'] = false;

                        if ($attendance?->not_checked_in_status === ConfirmationStatus::Pending) {
                            $payload['not_checked_in_status'] = null;
                        }
                    }

                    if (! $statusLocked) {
                        if (! $countsTowardAttendance) {
                            $payload['status'] = AttendanceStatus::Present->value;
                            $payload['late_minutes'] = 0;
                        } elseif ($firstTap->tapped_at->greaterThan($lateDeadline)) {
                            $payload['status'] = AttendanceStatus::Late->value;
                            $payload['late_minutes'] = (int) $onTimeUntil->diffInMinutes($firstTap->tapped_at);
                        } else {
                            $payload['status'] = AttendanceStatus::Present->value;
                            $payload['late_minutes'] = 0;
                        }

                        $payload['source'] = AttendanceSource::Kiosk->value;
                    }

                    if (! $checkOutLocked) {
                        if ($lastOutTap !== null) {
                            $payload['check_out_at'] = $lastOutTap->tapped_at;
                            $payload['check_out_photo_path'] = $lastOutTap->photo_path;
                            $payload['not_checked_out'] = false;

                            if ($countsTowardAttendance && $lastOutTap->tapped_at->lessThan($checkOutStart)) {
                                $payload['early_leave'] = true;

                                if (! in_array($attendance?->early_leave_status, [ConfirmationStatus::Confirmed, ConfirmationStatus::Rejected], true)) {
                                    $payload['early_leave_status'] = ConfirmationStatus::Pending->value;
                                }
                            } else {
                                $payload['early_leave'] = false;
                                $payload['early_leave_status'] = null;
                            }
                        } else {
                            $payload['check_out_at'] = null;
                            $payload['check_out_photo_path'] = null;
                            $payload['not_checked_out'] = true;
                            $payload['early_leave'] = false;
                            $payload['early_leave_status'] = null;
                        }
                    }
                }
            }

            if ($attendance === null) {
                $saved = Attendance::query()->create(array_merge([
                    'student_id' => $lockedStudent->id,
                    'date' => $dateStr,
                    'status' => AttendanceStatus::Present->value,
                    'source' => AttendanceSource::Kiosk->value,
                ], $payload));

                $this->syncCoaching->execute($saved);

                return $saved;
            }

            $attendance->update($payload);
            $fresh = $attendance->fresh();
            $this->syncCoaching->execute($fresh);

            return $fresh;
        });
    }
}
