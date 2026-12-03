<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingType;
use App\Models\Holiday;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

function createUserWithRole4A(UserRole $role): User
{
    test()->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole($role->value);

    return $user;
}

test('dashboard returns role-scoped summary and 7-day trend', function () {
    $principal = createUserWithRole4A(UserRole::Principal);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '1A']);
    $student = Student::factory()->create();
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'date' => now('Asia/Jakarta')->toDateString(),
        'status' => AttendanceStatus::Present->value,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $res = $this->actingAs($principal)->get(route('dashboard'))->assertOk();
    $props = $res->viewData('page')['props'];

    expect($props['stats']['total_students'])->toBe(1)
        ->and($props['stats']['present'])->toBe(1)
        ->and($props['trend'])->toHaveCount(7);
});

test('daily report, monthly matrix (excluding holidays from totals), late history, and coaching recap are accurate', function () {
    $principal = createUserWithRole4A(UserRole::Principal);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'grade_level' => 3, 'name' => '3A']);

    $student1 = Student::factory()->create(['name' => 'Andi']);
    $student2 = Student::factory()->create(['name' => 'Budi']);

    foreach ([$student1, $student2] as $s) {
        StudentEnrollment::query()->create([
            'student_id' => $s->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);
    }

    // Active schedule on Monday (day_of_week = 1)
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

    // 2026-12-07 (Monday): Andi Present, Budi hasn't tapped -> "Belum hadir"
    Attendance::query()->create([
        'student_id' => $student1->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present->value,
        'check_in_at' => '2026-12-07 06:45:00',
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $dailyRes = $this->actingAs($principal)
        ->get(route('reports.daily', ['date' => '2026-12-07', 'classroom_id' => $classroom->id]))
        ->assertOk();

    $dailyReport = $dailyRes->viewData('page')['props']['report'];
    expect($dailyReport['summary']['present'])->toBe(1)
        ->and($dailyReport['summary']['not_present_yet'])->toBe(1);

    // 2026-12-14 (Monday): Holiday + Present activity record (counts_toward_attendance = false)
    Holiday::query()->create([
        'date' => '2026-12-14',
        'name' => 'Libur Sekolah',
        'grade_level' => null,
    ]);
    Attendance::query()->create([
        'student_id' => $student1->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-14',
        'status' => AttendanceStatus::Present->value,
        'check_in_at' => '2026-12-14 08:00:00',
        'counts_toward_attendance' => false,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    // 2026-12-21 (Monday): Andi Late 15 minutes
    Attendance::query()->create([
        'student_id' => $student1->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-21',
        'status' => AttendanceStatus::Late->value,
        'late_minutes' => 15,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $monthlyRes = $this->actingAs($principal)
        ->get(route('reports.monthly', ['year' => 2026, 'month' => 12, 'classroom_id' => $classroom->id]))
        ->assertOk();

    $monthlyReport = $monthlyRes->viewData('page')['props']['report'];
    $andiRow = collect($monthlyReport['rows'])->firstWhere('student_id', $student1->id);

    // Holiday activity on 2026-12-14 must NOT be counted in present total!
    expect($andiRow['totals']['present'])->toBe(1)
        ->and($andiRow['totals']['late'])->toBe(1);

    $lateRes = $this->actingAs($principal)
        ->get(route('reports.late-history', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
        ->assertOk();

    $lateReport = $lateRes->viewData('page')['props']['report'];
    expect($lateReport['summary']['total_incidents'])->toBe(1)
        ->and($lateReport['summary']['total_minutes'])->toBe(15);

    $type = CoachingType::query()->create(['name' => 'Mengaji 5 menit', 'is_active' => true]);
    Coaching::query()->create([
        'student_id' => $student1->id,
        'coaching_type_id' => $type->id,
        'scheduled_date' => '2026-12-21',
        'status' => CoachingStatus::Completed->value,
    ]);

    $coachingRes = $this->actingAs($principal)
        ->get(route('reports.coaching', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
        ->assertOk();

    expect($coachingRes->viewData('page')['props']['report']['summary']['completed'])->toBe(1);
});

test('report authorization enforces principal all-class, homeroom own-class only, and rejects teacher and parent', function () {
    $principal = createUserWithRole4A(UserRole::Principal);
    $homeroom = createUserWithRole4A(UserRole::HomeroomTeacher);
    $teacher = createUserWithRole4A(UserRole::Teacher);
    $parent = createUserWithRole4A(UserRole::Parent);

    $year = AcademicYear::factory()->active()->create();
    $ownClass = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '2A', 'homeroom_teacher_id' => $homeroom->id]);
    $otherClass = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '2B']);

    $this->actingAs($principal)->get(route('reports.daily', ['classroom_id' => $otherClass->id]))->assertOk();

    $this->actingAs($homeroom)->get(route('reports.daily', ['classroom_id' => $ownClass->id]))->assertOk();
    $this->actingAs($homeroom)->get(route('reports.daily', ['classroom_id' => $otherClass->id]))->assertForbidden();

    $this->actingAs($teacher)->get(route('reports.daily'))->assertForbidden();
    $this->actingAs($teacher)->get(route('reports.monthly'))->assertForbidden();
    $this->actingAs($parent)->get(route('reports.daily'))->assertForbidden();
    $this->actingAs($parent)->get(route('reports.coaching'))->assertForbidden();
});
