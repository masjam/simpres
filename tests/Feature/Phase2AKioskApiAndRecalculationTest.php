<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\RfidCardStatus;
use App\Enums\TapResult;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\Classroom;
use App\Models\Holiday;
use App\Models\KioskDevice;
use App\Models\RfidCard;
use App\Models\SpecialSchedule;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TapLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function createPairedKiosk(string $name = 'Kiosk Gerbang'): array
{
    $token = Str::random(40);
    $device = KioskDevice::query()->create([
        'name' => $name,
        'location' => 'Lobi',
        'token_hash' => hash('sha256', $token),
        'is_active' => true,
    ]);

    return [$device->fresh(), $token];
}

function createEnrolledStudentWithCard(int $gradeLevel = 3, string $uid = '0011223344'): Student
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

test('kiosk api requires valid kiosk.auth token and bootstrap returns minimal data plus >=7 days schedule window', function () {
    $this->getJson('/api/kiosk/bootstrap')->assertUnauthorized();

    [, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(3, '0011223344');

    $today = CarbonImmutable::now('Asia/Jakarta');
    AttendanceSchedule::query()->create([
        'day_of_week' => $today->dayOfWeekIso,
        'grade_level' => 3,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:00:00',
        'check_out_end' => '14:00:00',
        'is_active' => true,
    ]);

    Holiday::query()->create([
        'date' => $today->addDays(7)->toDateString(),
        'name' => 'Libur Sekolah',
        'grade_level' => null,
    ]);

    SpecialSchedule::query()->create([
        'date' => $today->addDays(6)->toDateString(),
        'grade_level' => null,
        'name' => 'Ujian Tengah Semester',
        'check_in_start' => '06:30:00',
        'on_time_until' => '07:15:00',
        'late_tolerance_minutes' => 0,
        'check_out_start' => '10:30:00',
        'check_out_end' => '11:30:00',
        'is_active' => true,
    ]);

    $response = $this->withHeader('X-Kiosk-Token', $token)
        ->getJson('/api/kiosk/bootstrap')
        ->assertOk()
        ->assertJsonStructure([
            'server_time',
            'device' => ['id', 'name', 'location'],
            'students' => [['student_id', 'uid', 'name', 'nickname', 'classroom_name', 'grade_level']],
            'schedules',
            'special_schedules',
            'holidays',
        ]);

    expect($response->json('students.0.uid'))->toBe('0011223344')
        ->and($response->json('students.0.name'))->toBe($student->name)
        ->and($response->json('holidays'))->toHaveCount(1)
        ->and($response->json('special_schedules'))->toHaveCount(1);
});

test('tap is idempotent by uuid and logs unknown and inactive cards', function () {
    [$device, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(2, '0022334455');

    $monday = CarbonImmutable::parse('2026-12-07 06:45:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($monday);

    AttendanceSchedule::query()->create([
        'day_of_week' => 1,
        'grade_level' => 2,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '11:30:00',
        'check_out_end' => '13:00:00',
        'is_active' => true,
    ]);

    $uuid = (string) Str::uuid();
    $payload = [
        'uuid' => $uuid,
        'uid' => '0022334455',
        'tapped_at' => $monday->toIso8601String(),
        'clock_offset_seconds' => 0,
    ];

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', $payload)
        ->assertOk()
        ->assertJsonPath('duplicate', false)
        ->assertJsonPath('result', TapResult::AcceptedIn->value);

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', $payload)
        ->assertOk()
        ->assertJsonPath('duplicate', true);

    expect(TapLog::query()->where('uuid', $uuid)->count())->toBe(1);

    // Unknown card still logged
    $unknownUuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $unknownUuid,
            'uid' => '9999999999',
            'tapped_at' => $monday->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::UnknownCard->value);

    expect(TapLog::query()->where('uuid', $unknownUuid)->value('result'))->toBe(TapResult::UnknownCard);

    // Inactive card still logged
    $student->activeRfidCard->update(['status' => RfidCardStatus::Inactive->value]);
    $inactiveUuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $inactiveUuid,
            'uid' => '0022334455',
            'tapped_at' => $monday->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::InactiveCard->value);

    expect(TapLog::query()->where('uuid', $inactiveUuid)->value('result'))->toBe(TapResult::InactiveCard);
    CarbonImmutable::setTestNow();
});

test('30-minute double tap rule, early leave pending, and normal checkout clearing early leave', function () {
    [, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(4, '0033445566');

    AttendanceSchedule::query()->create([
        'day_of_week' => 1,
        'grade_level' => 4,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:30:00',
        'check_out_end' => '14:00:00',
        'is_active' => true,
    ]);

    $base = CarbonImmutable::parse('2026-12-07 06:50:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($base->addHours(7));

    // Check in 06:50
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0033445566',
            'tapped_at' => $base->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::AcceptedIn->value);

    // Double tap 07:05 (< 30 min) ignored
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0033445566',
            'tapped_at' => $base->addMinutes(15)->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::IgnoredDoubleTap->value);

    $attendance = Attendance::query()->where('student_id', $student->id)->firstOrFail();
    expect($attendance->check_out_at)->toBeNull()
        ->and($attendance->not_checked_out)->toBeTrue();

    // Tap at 10:30 (>= 30 min, < check_out_start 12:30) -> early_leave pending
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0033445566',
            'tapped_at' => '2026-12-07T10:30:00+07:00',
        ])
        ->assertOk()
        ->assertJsonPath('attendance.early_leave', true);

    $attendance->refresh();
    expect($attendance->early_leave)->toBeTrue()
        ->and($attendance->early_leave_status)->toBe(ConfirmationStatus::Pending);

    // Normal checkout tap at 12:40 -> clears early_leave pending
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0033445566',
            'tapped_at' => '2026-12-07T12:40:00+07:00',
        ])
        ->assertOk()
        ->assertJsonPath('attendance.early_leave', false);

    $attendance->refresh();
    expect($attendance->early_leave)->toBeFalse()
        ->and($attendance->early_leave_status)->toBeNull()
        ->and($attendance->check_out_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('12:40');

    CarbonImmutable::setTestNow();
});

test('first tap at or after check_out_start sets provisional present with not_checked_in pending', function () {
    [, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(5, '0044556677');

    AttendanceSchedule::query()->create([
        'day_of_week' => 1,
        'grade_level' => 5,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:30:00',
        'check_out_end' => '14:00:00',
        'is_active' => true,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:35:00', 'Asia/Jakarta'));

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0044556677',
            'tapped_at' => '2026-12-07T12:35:00+07:00',
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::AcceptedOut->value)
        ->assertJsonPath('attendance.not_checked_in', true);

    $attendance = Attendance::query()->where('student_id', $student->id)->firstOrFail();
    expect($attendance->status)->toBe(AttendanceStatus::Present)
        ->and($attendance->check_in_at)->toBeNull()
        ->and($attendance->check_out_at)->not->toBeNull()
        ->and($attendance->not_checked_in)->toBeTrue()
        ->and($attendance->not_checked_in_status)->toBe(ConfirmationStatus::Pending);

    CarbonImmutable::setTestNow();
});

test('offline sync handles out-of-order taps, post-absent recovery, and respects 3 manual locks', function () {
    [, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(6, '0055667788');
    $lockedStudent = createEnrolledStudentWithCard(6, '0066778899');

    AttendanceSchedule::query()->create([
        'day_of_week' => 1,
        'grade_level' => 6,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:30:00',
        'check_out_end' => '14:00:00',
        'is_active' => true,
    ]);

    // Simulate job marking student Absent earlier
    Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $student->activeEnrollment->classroom_id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Absent->value,
        'source' => AttendanceSource::Job->value,
        'is_status_locked' => false,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 16:00:00', 'Asia/Jakarta'));

    // Afternoon tap arrives first, then offline morning tap (07:15 -> late 15 min) arrives later
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0055667788',
            'tapped_at' => '2026-12-07T12:45:00+07:00',
            'clock_offset_seconds' => 0,
        ])
        ->assertOk();

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/sync-offline', [
            'taps' => [[
                'uuid' => (string) Str::uuid(),
                'uid' => '0055667788',
                'tapped_at' => '2026-12-07T07:15:00+07:00',
                'clock_offset_seconds' => 0,
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('synced', 1);

    $attendance = Attendance::query()->where('student_id', $student->id)->firstOrFail();
    expect($attendance->status)->toBe(AttendanceStatus::Late)
        ->and($attendance->late_minutes)->toBe(15)
        ->and($attendance->source)->toBe(AttendanceSource::Kiosk)
        ->and($attendance->not_checked_in)->toBeFalse()
        ->and($attendance->check_in_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('07:15')
        ->and($attendance->check_out_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('12:45');

    // Now test 3 locks: status and check_in locked, check_out unlocked
    Attendance::query()->create([
        'student_id' => $lockedStudent->id,
        'classroom_id' => $lockedStudent->activeEnrollment->classroom_id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present->value,
        'check_in_at' => '2026-12-07 06:55:00',
        'is_status_locked' => true,
        'is_check_in_locked' => true,
        'is_check_out_locked' => false,
        'source' => AttendanceSource::Manual->value,
    ]);

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/sync-offline', [
            'taps' => [
                [
                    'uuid' => (string) Str::uuid(),
                    'uid' => '0066778899',
                    'tapped_at' => '2026-12-07T07:30:00+07:00',
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'uid' => '0066778899',
                    'tapped_at' => '2026-12-07T12:50:00+07:00',
                ],
            ],
        ])
        ->assertOk();

    $lockedAttendance = Attendance::query()->where('student_id', $lockedStudent->id)->firstOrFail();
    expect($lockedAttendance->status)->toBe(AttendanceStatus::Present)
        ->and($lockedAttendance->check_in_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('06:55')
        ->and($lockedAttendance->check_out_at->setTimezone('Asia/Jakarta')->format('H:i'))->toBe('12:50');

    CarbonImmutable::setTestNow();
});

test('suspicious time flags future or clock-offset taps, not delayed offline taps', function () {
    [, $token] = createPairedKiosk();
    createEnrolledStudentWithCard(1, '0077889900');

    $now = CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($now);

    // Delayed offline tap (3 hours ago, offset 0) -> NOT suspicious
    $normalOfflineUuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $normalOfflineUuid,
            'uid' => '0077889900',
            'tapped_at' => $now->subHours(3)->toIso8601String(),
            'clock_offset_seconds' => 0,
        ])
        ->assertOk()
        ->assertJsonPath('is_suspicious_time', false);

    // Future tap -> suspicious
    $futureUuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $futureUuid,
            'uid' => '0077889900',
            'tapped_at' => $now->addMinutes(10)->toIso8601String(),
            'clock_offset_seconds' => 0,
        ])
        ->assertOk()
        ->assertJsonPath('is_suspicious_time', true);

    // Large clock offset -> suspicious
    $offsetUuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $offsetUuid,
            'uid' => '0077889900',
            'tapped_at' => $now->subMinutes(5)->toIso8601String(),
            'clock_offset_seconds' => 300,
        ])
        ->assertOk()
        ->assertJsonPath('is_suspicious_time', true);

    CarbonImmutable::setTestNow();
});

test('holidays, special schedules on holidays, and sick/excused conflict rules', function () {
    [, $token] = createPairedKiosk();
    $student = createEnrolledStudentWithCard(3, '0088990011');
    $sickStudent = createEnrolledStudentWithCard(3, '0088990022');

    // Holiday with special schedule -> counts_toward_attendance remains false, no late
    Holiday::query()->create([
        'date' => '2026-12-12',
        'name' => 'Kegiatan Sabtu',
        'grade_level' => null,
    ]);
    SpecialSchedule::query()->create([
        'date' => '2026-12-12',
        'grade_level' => null,
        'name' => 'Lomba Sekolah',
        'check_in_start' => '07:00:00',
        'on_time_until' => '07:30:00',
        'late_tolerance_minutes' => 0,
        'check_out_start' => '11:00:00',
        'check_out_end' => '12:00:00',
        'is_active' => true,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Jakarta'));

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0088990011',
            'tapped_at' => '2026-12-12T08:30:00+07:00',
        ])
        ->assertOk()
        ->assertJsonPath('attendance.counts_toward_attendance', false)
        ->assertJsonPath('attendance.status', AttendanceStatus::Present->value);

    // Sick student tap -> conflict_excused warning without overwriting attendance
    Attendance::query()->create([
        'student_id' => $sickStudent->id,
        'classroom_id' => $sickStudent->activeEnrollment->classroom_id,
        'date' => '2026-12-12',
        'status' => AttendanceStatus::Sick->value,
        'source' => AttendanceSource::Manual->value,
    ]);

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson('/api/kiosk/tap', [
            'uuid' => (string) Str::uuid(),
            'uid' => '0088990022',
            'tapped_at' => '2026-12-12T08:30:00+07:00',
        ])
        ->assertOk()
        ->assertJsonPath('result', TapResult::ConflictExcused->value)
        ->assertJsonPath('warning', true);

    expect(Attendance::query()->where('student_id', $sickStudent->id)->value('status'))
        ->toBe(AttendanceStatus::Sick);

    CarbonImmutable::setTestNow();
});

test('kiosk photo upload enforces ownership, validation, private storage, and officer pin check', function () {
    Storage::fake('local');

    [, $tokenA] = createPairedKiosk('Kiosk A');
    [, $tokenB] = createPairedKiosk('Kiosk B');
    $student = createEnrolledStudentWithCard(1, '0099001122');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 06:45:00', 'Asia/Jakarta'));

    $uuid = (string) Str::uuid();
    $this->withHeader('X-Kiosk-Token', $tokenA)
        ->postJson('/api/kiosk/tap', [
            'uuid' => $uuid,
            'uid' => '0099001122',
            'tapped_at' => '2026-12-07T06:45:00+07:00',
        ])
        ->assertOk();

    // Kiosk B cannot upload photo for Kiosk A's tap
    $this->withHeader('X-Kiosk-Token', $tokenB)
        ->postJson("/api/kiosk/tap/{$uuid}/photo", [
            'photo' => UploadedFile::fake()->image('tap.jpg', 320, 240),
        ])
        ->assertForbidden();

    // Kiosk A uploads valid photo to private local disk
    $this->withHeader('X-Kiosk-Token', $tokenA)
        ->postJson("/api/kiosk/tap/{$uuid}/photo", [
            'photo' => UploadedFile::fake()->image('tap.jpg', 320, 240),
        ])
        ->assertOk()
        ->assertJsonPath('photo_uploaded', true);

    $tapLog = TapLog::query()->where('uuid', $uuid)->firstOrFail();
    expect($tapLog->photo_path)->not->toBeNull();
    Storage::disk('local')->assertExists($tapLog->photo_path);

    $attendance = Attendance::query()->where('student_id', $student->id)->firstOrFail();
    expect($attendance->check_in_photo_path)->toBe($tapLog->photo_path);

    // Officer PIN verification
    config(['kiosk.officer_pin' => '654321']);
    $this->withHeader('X-Kiosk-Token', $tokenA)
        ->postJson('/api/kiosk/verify-pin', ['pin' => '000000'])
        ->assertUnprocessable();

    $this->withHeader('X-Kiosk-Token', $tokenA)
        ->postJson('/api/kiosk/verify-pin', ['pin' => '654321'])
        ->assertOk()
        ->assertJsonPath('valid', true);

    CarbonImmutable::setTestNow();
});
