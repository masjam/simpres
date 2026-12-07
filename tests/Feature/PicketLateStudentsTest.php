<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\LateReasonType;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingType;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function setupPicketLateScenario(): array
{
    test()->seed(RolePermissionSeeder::class);

    $picket = User::factory()->create(['is_active' => true]);
    $picket->assignRole(UserRole::PicketTeacher->value);

    $parent = User::factory()->create(['is_active' => true]);
    $parent->assignRole(UserRole::Parent->value);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 2,
        'name' => '2A',
    ]);

    $lateStudent = Student::factory()->create(['nis' => '008801', 'name' => 'Zaid Terlambat']);
    $presentStudent = Student::factory()->create(['nis' => '008802', 'name' => 'Ali Tepat Waktu']);

    foreach ([$lateStudent, $presentStudent] as $student) {
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);
    }

    $now = CarbonImmutable::parse('2026-12-07 07:30:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($now);

    $lateAttendance = Attendance::query()->create([
        'student_id' => $lateStudent->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Late,
        'check_in_at' => $now->setTime(7, 20),
        'late_minutes' => 20,
        'source' => AttendanceSource::Kiosk,
    ]);

    Attendance::query()->create([
        'student_id' => $presentStudent->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present,
        'check_in_at' => $now->setTime(6, 50),
        'late_minutes' => 0,
        'source' => AttendanceSource::Kiosk,
    ]);

    return [$picket, $parent, $lateAttendance];
}

test('picket teacher can view today late students and all five late reason options', function () {
    [$picket, $parent, $lateAttendance] = setupPicketLateScenario();

    $this->actingAs($parent)
        ->get(route('picket.late-students.index'))
        ->assertForbidden();

    $this->actingAs($picket)
        ->get(route('picket.late-students.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Picket/LateStudents')
            ->has('lateStudents.data', 1)
            ->where('lateStudents.data.0.id', $lateAttendance->id)
            ->where('lateStudents.data.0.musholla_quran_done', false)
            ->has('lateReasonOptions', 5)
            ->where('lateReasonOptions.0.label', 'Macet')
            ->where('lateReasonOptions.1.label', 'Kendaraan bermasalah')
            ->where('lateReasonOptions.2.label', 'Kesiangan')
            ->where('lateReasonOptions.3.label', 'Ortu ada keperluan')
            ->where('lateReasonOptions.4.label', 'Lainnya')
        );
});

test('picket teacher can toggle musholla quran checklist and record late reasons including manual other note', function () {
    [$picket, , $lateAttendance] = setupPicketLateScenario();

    $this->actingAs($picket)
        ->patch(route('picket.late-students.musholla-quran', $lateAttendance), ['completed' => true])
        ->assertRedirect();

    $musholaType = CoachingType::query()->where('name', 'Mengaji 5 menit di mushola')->firstOrFail();
    $coaching = Coaching::query()
        ->where('attendance_id', $lateAttendance->id)
        ->where('coaching_type_id', $musholaType->id)
        ->firstOrFail();

    expect($coaching->status)->toBe(CoachingStatus::Completed)
        ->and($coaching->handled_by)->toBe($picket->id);

    $this->actingAs($picket)
        ->patch(route('picket.late-students.musholla-quran', $lateAttendance), ['completed' => false])
        ->assertRedirect();

    expect($coaching->fresh()->status)->toBe(CoachingStatus::Pending);

    $this->actingAs($picket)
        ->patch(route('picket.attendance.late-reason', $lateAttendance), [
            'late_reason_type' => LateReasonType::VehicleTrouble->value,
        ])
        ->assertRedirect();

    expect($lateAttendance->fresh()->late_reason_type)->toBe(LateReasonType::VehicleTrouble);

    // Selecting "Lainnya" requires manual note
    $this->actingAs($picket)
        ->patch(route('picket.attendance.late-reason', $lateAttendance), [
            'late_reason_type' => LateReasonType::Other->value,
            'late_reason_note' => '',
        ])
        ->assertSessionHasErrors('late_reason_note');

    $this->actingAs($picket)
        ->patch(route('picket.attendance.late-reason', $lateAttendance), [
            'late_reason_type' => LateReasonType::Other->value,
            'late_reason_note' => 'Ban motor bocor di jalan',
        ])
        ->assertRedirect();

    expect($lateAttendance->fresh()->late_reason_type)->toBe(LateReasonType::Other)
        ->and($lateAttendance->fresh()->late_reason_note)->toBe('Ban motor bocor di jalan');
});
