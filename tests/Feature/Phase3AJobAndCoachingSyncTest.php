<?php

use App\Actions\Attendance\RecalculateAttendanceFromTapLogsAction;
use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\CoachingTriggerType;
use App\Enums\ConfirmationStatus;
use App\Enums\RfidCardStatus;
use App\Enums\TapResult;
use App\Jobs\MarkAbsentStudentsJob;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingRule;
use App\Models\CoachingType;
use App\Models\Holiday;
use App\Models\RfidCard;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TapLog;
use Carbon\CarbonImmutable;
use Database\Seeders\CoachingSeeder;
use Illuminate\Support\Str;

function setupStudentForPhase3A(int $gradeLevel = 4, string $uid = '0011001100'): Student
{
    $year = AcademicYear::query()->where('is_active', true)->first()
        ?? AcademicYear::factory()->active()->create();

    $classroom = Classroom::query()->firstOrCreate(
        [
            'academic_year_id' => $year->id,
            'name' => "{$gradeLevel}A",
        ],
        [
            'grade_level' => $gradeLevel,
        ],
    );

    $student = Student::factory()->create();

    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    RfidCard::query()->create([
        'uid' => $uid,
        'student_id' => $student->id,
        'status' => RfidCardStatus::Active->value,
        'issued_at' => now(),
    ]);

    return $student->fresh(['activeEnrollment.classroom', 'activeRfidCard']);
}

test('MarkAbsentStudentsJob marks absent exactly 120 minutes after check_out_end and skips holidays, locked, and not_checked_in', function () {
    $absentStudent = setupStudentForPhase3A(4, '0011001101');
    $notCheckedInStudent = setupStudentForPhase3A(4, '0011001102');
    $lockedStudent = setupStudentForPhase3A(4, '0011001103');

    AttendanceSchedule::query()->create([
        'day_of_week' => 1, // Monday 2026-12-07
        'grade_level' => 4,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:30:00',
        'check_out_end' => '13:00:00',
        'is_active' => true,
    ]);

    // Provisional Present (not_checked_in) must NOT be marked Absent
    Attendance::query()->create([
        'student_id' => $notCheckedInStudent->id,
        'classroom_id' => $notCheckedInStudent->activeEnrollment->classroom_id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present->value,
        'check_out_at' => '2026-12-07 12:35:00',
        'not_checked_in' => true,
        'not_checked_in_status' => ConfirmationStatus::Pending->value,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    // Locked status row must NOT be touched
    Attendance::query()->create([
        'student_id' => $lockedStudent->id,
        'classroom_id' => $lockedStudent->activeEnrollment->classroom_id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Excused->value,
        'is_status_locked' => true,
        'source' => AttendanceSource::Manual->value,
    ]);

    // At 14:59 (119 minutes after 13:00) -> should NOT mark absent
    $markedEarly = (new MarkAbsentStudentsJob('2026-12-07T14:59:00+07:00'))
        ->handle(app(ResolveScheduleForDateAction::class));
    expect($markedEarly)->toBe(0);

    // At 15:00 (120 minutes after 13:00) -> marks only $absentStudent
    $markedOnTime = (new MarkAbsentStudentsJob('2026-12-07T15:00:00+07:00'))
        ->handle(app(ResolveScheduleForDateAction::class));

    expect($markedOnTime)->toBe(1)
        ->and(Attendance::query()->where('student_id', $absentStudent->id)->value('status'))->toBe(AttendanceStatus::Absent)
        ->and(Attendance::query()->where('student_id', $absentStudent->id)->value('source'))->toBe(AttendanceSource::Job)
        ->and(Attendance::query()->where('student_id', $notCheckedInStudent->id)->value('status'))->toBe(AttendanceStatus::Present)
        ->and(Attendance::query()->where('student_id', $lockedStudent->id)->value('status'))->toBe(AttendanceStatus::Excused);

    // Holiday -> skipped completely
    $holidayStudent = setupStudentForPhase3A(4, '0011001104');
    Holiday::query()->create([
        'date' => '2026-12-14',
        'name' => 'Libur Nasional',
        'grade_level' => null,
    ]);

    $markedHoliday = (new MarkAbsentStudentsJob('2026-12-14T16:00:00+07:00'))
        ->handle(app(ResolveScheduleForDateAction::class));

    expect($markedHoliday)->toBe(0)
        ->and(Attendance::query()->where('student_id', $holidayStudent->id)->whereDate('date', '2026-12-14')->exists())->toBeFalse();
});

test('coaching sync is idempotent, cancels when no longer late, preserves completed, and reactivates when late again', function () {
    $this->seed(CoachingSeeder::class);

    $student = setupStudentForPhase3A(3, '0022001101');
    AttendanceSchedule::query()->create([
        'day_of_week' => 1,
        'grade_level' => 3,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:00:00',
        'check_out_end' => '13:00:00',
        'is_active' => true,
    ]);

    // Late tap at 07:20 -> triggers pending coaching
    $lateTap = TapLog::query()->create([
        'uuid' => (string) Str::uuid(),
        'student_id' => $student->id,
        'uid' => '0022001101',
        'tapped_at' => '2026-12-07 07:20:00',
        'received_at' => '2026-12-07 07:20:01',
        'result' => TapResult::AcceptedIn->value,
    ]);

    $recalculate = app(RecalculateAttendanceFromTapLogsAction::class);
    $attendance = $recalculate->execute($student, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));

    expect($attendance->status)->toBe(AttendanceStatus::Late)
        ->and(Coaching::query()->where('attendance_id', $attendance->id)->count())->toBe(1)
        ->and(Coaching::query()->where('attendance_id', $attendance->id)->value('status'))->toBe(CoachingStatus::Pending);

    // Re-running recalculation does not duplicate coaching
    $recalculate->execute($student, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));
    expect(Coaching::query()->where('attendance_id', $attendance->id)->count())->toBe(1);

    // Earlier offline tap arrives (06:50 on time) -> status becomes Present -> coaching auto-cancelled
    $earlyTap = TapLog::query()->create([
        'uuid' => (string) Str::uuid(),
        'student_id' => $student->id,
        'uid' => '0022001101',
        'tapped_at' => '2026-12-07 06:50:00',
        'received_at' => '2026-12-07 08:00:00',
        'result' => TapResult::AcceptedIn->value,
    ]);

    $attendance = $recalculate->execute($student, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));
    expect($attendance->status)->toBe(AttendanceStatus::Present)
        ->and(Coaching::query()->where('attendance_id', $attendance->id)->value('status'))->toBe(CoachingStatus::Cancelled);

    // If status returns to Late (e.g. erroneous tap removed & recalculated), cancelled coaching reactivates to pending
    $earlyTap->delete();
    $attendance = $recalculate->execute($student, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));
    expect($attendance->status)->toBe(AttendanceStatus::Late)
        ->and(Coaching::query()->where('attendance_id', $attendance->id)->value('status'))->toBe(CoachingStatus::Pending);

    // Mark coaching completed, then excuse late -> completed coaching MUST remain completed
    $coaching = Coaching::query()->where('attendance_id', $attendance->id)->firstOrFail();
    $coaching->update(['status' => CoachingStatus::Completed->value, 'completed_at' => now()]);
    $attendance->update(['late_excused' => true]);

    app(SyncCoachingForAttendanceAction::class)->execute($attendance->fresh());
    expect($coaching->fresh()->status)->toBe(CoachingStatus::Completed);

    // Silence unused variable lint
    expect($lateTap->id)->toBeInt();
});

test('cumulative late coaching rule triggers when threshold within period_days is met', function () {
    $student = setupStudentForPhase3A(5, '0033001101');
    $type = CoachingType::query()->create(['name' => 'Konseling Kedisiplinan', 'is_active' => true]);
    CoachingRule::query()->create([
        'coaching_type_id' => $type->id,
        'trigger_type' => CoachingTriggerType::CumulativeLate->value,
        'threshold_count' => 2,
        'period_days' => 7,
        'is_active' => true,
    ]);

    $firstLate = Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $student->activeEnrollment->classroom_id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Late->value,
        'late_minutes' => 10,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    app(SyncCoachingForAttendanceAction::class)->execute($firstLate);
    expect(Coaching::query()->where('attendance_id', $firstLate->id)->exists())->toBeFalse();

    $secondLate = Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $student->activeEnrollment->classroom_id,
        'date' => '2026-12-08',
        'status' => AttendanceStatus::Late->value,
        'late_minutes' => 12,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    app(SyncCoachingForAttendanceAction::class)->execute($secondLate);
    expect(Coaching::query()->where('attendance_id', $secondLate->id)->where('coaching_type_id', $type->id)->exists())->toBeTrue();
});
