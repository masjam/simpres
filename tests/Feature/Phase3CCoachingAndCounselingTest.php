<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\CoachingTriggerType;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingRule;
use App\Models\CoachingType;
use App\Models\CounselingNote;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

function createRoleUserFor3C(UserRole $role): User
{
    test()->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole($role->value);

    return $user;
}

test('admin can manage coaching types and coaching rules', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = createVerifiedAdmin();
    $teacher = createRoleUserFor3C(UserRole::Teacher);

    $this->actingAs($teacher)->get(route('admin.coaching-types.index'))->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.coaching-types.store'), [
            'name' => 'Menulis Refleksi',
            'description' => 'Menulis refleksi singkat selama 5 menit',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.coaching-types.index'));

    $type = CoachingType::query()->where('name', 'Menulis Refleksi')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.coaching-rules.store'), [
            'coaching_type_id' => $type->id,
            'trigger_type' => CoachingTriggerType::CumulativeLate->value,
            'threshold_count' => 3,
            'period_days' => 14,
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.coaching-rules.index'));

    expect(CoachingRule::query()->where('coaching_type_id', $type->id)->where('threshold_count', 3)->exists())->toBeTrue();
});

test('picket teacher can view coachings, add manual coaching, and mark completed with notes', function () {
    $picket = createRoleUserFor3C(UserRole::PicketTeacher);
    $parent = createRoleUserFor3C(UserRole::Parent);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '3A']);
    $student = Student::factory()->create();
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    $type = CoachingType::query()->create(['name' => 'Membaca di perpustakaan', 'is_active' => true]);

    $this->actingAs($parent)->get(route('picket.coachings.index'))->assertForbidden();
    $this->actingAs($picket)->get(route('picket.coachings.index'))->assertOk();

    $this->actingAs($picket)
        ->post(route('picket.coachings.store'), [
            'student_id' => $student->id,
            'coaching_type_id' => $type->id,
            'scheduled_date' => now('Asia/Jakarta')->toDateString(),
            'notes' => 'Pembinaan manual',
        ])
        ->assertSessionHasNoErrors();

    $coaching = Coaching::query()->where('student_id', $student->id)->firstOrFail();
    expect($coaching->status)->toBe(CoachingStatus::Pending);

    $this->actingAs($picket)
        ->patch(route('picket.coachings.update', $coaching), [
            'status' => CoachingStatus::Completed->value,
            'notes' => 'Siswa selesai membaca dengan tertib',
        ])
        ->assertSessionHasNoErrors();

    $coaching->refresh();
    expect($coaching->status)->toBe(CoachingStatus::Completed)
        ->and($coaching->handled_by)->toBe($picket->id)
        ->and($coaching->completed_at)->not->toBeNull();
});

test('counselor can view late students, coaching history, and record counseling notes', function () {
    $counselor = createRoleUserFor3C(UserRole::Counselor);
    $teacher = createRoleUserFor3C(UserRole::Teacher);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '5A']);
    $student = Student::factory()->create();
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    $attendance = Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'date' => now('Asia/Jakarta')->toDateString(),
        'status' => AttendanceStatus::Late->value,
        'late_minutes' => 20,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $type = CoachingType::query()->create(['name' => 'Mengaji 5 menit', 'is_active' => true]);
    $coaching = Coaching::query()->create([
        'student_id' => $student->id,
        'attendance_id' => $attendance->id,
        'coaching_type_id' => $type->id,
        'scheduled_date' => now('Asia/Jakarta')->toDateString(),
        'status' => CoachingStatus::Pending->value,
    ]);

    $this->actingAs($teacher)->get(route('counseling.late-students'))->assertForbidden();

    $lateRes = $this->actingAs($counselor)->get(route('counseling.late-students'))->assertOk();
    expect($lateRes->viewData('page')['props']['students']['data'])->toHaveCount(1);

    $this->actingAs($counselor)->get(route('counseling.coachings'))->assertOk();

    $this->actingAs($counselor)
        ->post(route('counseling.notes.store'), [
            'student_id' => $student->id,
            'coaching_id' => $coaching->id,
            'note' => 'Sudah berdiskusi dengan wali murid terkait jadwal berangkat.',
        ])
        ->assertSessionHasNoErrors();

    expect(CounselingNote::query()->where('student_id', $student->id)->where('counselor_id', $counselor->id)->exists())->toBeTrue();
});
