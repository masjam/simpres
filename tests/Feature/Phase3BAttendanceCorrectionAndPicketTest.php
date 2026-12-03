<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\LateReasonType;
use App\Enums\TapResult;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Coaching;
use App\Models\CoachingType;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TapLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

function createUserWithRole(UserRole $role): User
{
    test()->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole($role->value);

    return $user;
}

function createClassroomWithStudent(?User $homeroomTeacher = null, string $className = '4A'): array
{
    $year = AcademicYear::query()->where('is_active', true)->first()
        ?? AcademicYear::factory()->active()->create();

    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 4,
        'name' => $className,
        'homeroom_teacher_id' => $homeroomTeacher?->id,
    ]);

    $student = Student::factory()->create();

    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    return [$classroom, $student];
}

test('homeroom teacher sees virtual Belum hadir and can input backdated Sick/Excused with attachment and audit log', function () {
    Storage::fake('local');

    $homeroom = createUserWithRole(UserRole::HomeroomTeacher);
    $otherHomeroom = createUserWithRole(UserRole::HomeroomTeacher);
    [$classroom, $student] = createClassroomWithStudent($homeroom, '4A');
    [, $otherStudent] = createClassroomWithStudent($otherHomeroom, '4B');

    $today = now('Asia/Jakarta')->toDateString();
    $yesterday = now('Asia/Jakarta')->subDay()->toDateString();

    $res = $this->actingAs($homeroom)
        ->get(route('homeroom.attendance.index', ['date' => $today]))
        ->assertOk();

    $rows = $res->viewData('page')['props']['rows'];
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['status_label'])->toBe('Belum hadir');

    // Backdate Sick with attachment
    $this->actingAs($homeroom)
        ->post(route('homeroom.attendance.excused'), [
            'student_id' => $student->id,
            'date' => $yesterday,
            'status' => AttendanceStatus::Sick->value,
            'notes' => 'Demam tinggi, surat dokter terlampir',
            'attachment' => UploadedFile::fake()->image('surat-sakit.jpg'),
        ])
        ->assertSessionHasNoErrors();

    $att = Attendance::query()
        ->where('student_id', $student->id)
        ->whereDate('date', $yesterday)
        ->firstOrFail();

    expect($att->status)->toBe(AttendanceStatus::Sick)
        ->and($att->is_status_locked)->toBeTrue()
        ->and($att->recorded_by)->toBe($homeroom->id)
        ->and($att->attachment_path)->not->toBeNull();

    Storage::disk('local')->assertExists($att->attachment_path);

    expect(Activity::query()->where('subject_type', Attendance::class)->where('subject_id', $att->id)->exists())->toBeTrue();

    // Other homeroom teacher's student is forbidden
    $this->actingAs($homeroom)
        ->post(route('homeroom.attendance.excused'), [
            'student_id' => $otherStudent->id,
            'date' => $today,
            'status' => AttendanceStatus::Excused->value,
            'notes' => 'Izin keluarga',
        ])
        ->assertForbidden();
});

test('rejecting early_leave empties check_out_at while keeping tap_logs, and rejecting not_checked_in requires final status and reason', function () {
    $homeroom = createUserWithRole(UserRole::HomeroomTeacher);
    [$classroom, $student] = createClassroomWithStudent($homeroom, '5A');
    [, $student2] = createClassroomWithStudent($homeroom, '5B');

    $today = now('Asia/Jakarta')->toDateString();

    $tapLog = TapLog::query()->create([
        'uuid' => (string) Str::uuid(),
        'student_id' => $student->id,
        'uid' => '0011223344',
        'tapped_at' => "{$today} 10:15:00",
        'received_at' => "{$today} 10:15:01",
        'result' => TapResult::AcceptedOut->value,
    ]);

    $earlyAtt = Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'date' => $today,
        'status' => AttendanceStatus::Present->value,
        'check_in_at' => "{$today} 06:50:00",
        'check_out_at' => "{$today} 10:15:00",
        'early_leave' => true,
        'early_leave_status' => ConfirmationStatus::Pending->value,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $this->actingAs($homeroom)
        ->patch(route('homeroom.attendance.confirm-early-leave', $earlyAtt), [
            'decision' => ConfirmationStatus::Rejected->value,
            'note' => 'Belum izin wali kelas',
        ])
        ->assertSessionHasNoErrors();

    $earlyAtt->refresh();
    expect($earlyAtt->early_leave_status)->toBe(ConfirmationStatus::Rejected)
        ->and($earlyAtt->check_out_at)->toBeNull()
        ->and($earlyAtt->not_checked_out)->toBeTrue()
        ->and($earlyAtt->is_check_out_locked)->toBeTrue()
        ->and(TapLog::query()->whereKey($tapLog->id)->exists())->toBeTrue();

    // Rejecting not_checked_in without final_status/note fails validation, and with them empties check_out_at & sets final_status
    $notCheckedInAtt = Attendance::query()->create([
        'student_id' => $student2->id,
        'classroom_id' => $student2->activeEnrollment->classroom_id,
        'date' => $today,
        'status' => AttendanceStatus::Present->value,
        'check_out_at' => "{$today} 12:35:00",
        'not_checked_in' => true,
        'not_checked_in_status' => ConfirmationStatus::Pending->value,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $this->actingAs($homeroom)
        ->patch(route('homeroom.attendance.confirm-not-checked-in', $notCheckedInAtt), [
            'decision' => ConfirmationStatus::Rejected->value,
        ])
        ->assertSessionHasErrors(['final_status', 'note']);

    $this->actingAs($homeroom)
        ->patch(route('homeroom.attendance.confirm-not-checked-in', $notCheckedInAtt), [
            'decision' => ConfirmationStatus::Rejected->value,
            'final_status' => AttendanceStatus::Absent->value,
            'note' => 'Siswa tidak mengikuti pelajaran seharian',
        ])
        ->assertSessionHasNoErrors();

    $notCheckedInAtt->refresh();
    expect($notCheckedInAtt->not_checked_in_status)->toBe(ConfirmationStatus::Rejected)
        ->and($notCheckedInAtt->check_out_at)->toBeNull()
        ->and($notCheckedInAtt->status)->toBe(AttendanceStatus::Absent)
        ->and($notCheckedInAtt->is_status_locked)->toBeTrue();
});

test('excuse late records confirmer and timestamp and cancels pending coaching', function () {
    $homeroom = createUserWithRole(UserRole::HomeroomTeacher);
    [$classroom, $student] = createClassroomWithStudent($homeroom, '6A');

    $today = now('Asia/Jakarta')->toDateString();
    $lateAtt = Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'date' => $today,
        'status' => AttendanceStatus::Late->value,
        'late_minutes' => 15,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $type = CoachingType::query()->create(['name' => 'Mengaji 5 menit', 'is_active' => true]);
    $coaching = Coaching::query()->create([
        'student_id' => $student->id,
        'attendance_id' => $lateAtt->id,
        'coaching_type_id' => $type->id,
        'scheduled_date' => $today,
        'status' => CoachingStatus::Pending->value,
    ]);

    $this->actingAs($homeroom)
        ->patch(route('homeroom.attendance.excuse-late', $lateAtt), [
            'reason' => 'Terlambat karena ban bocor bersama orang tua',
        ])
        ->assertSessionHasNoErrors();

    $lateAtt->refresh();
    expect($lateAtt->late_excused)->toBeTrue()
        ->and($lateAtt->late_excused_by)->toBe($homeroom->id)
        ->and($lateAtt->late_excused_at)->not->toBeNull()
        ->and($coaching->fresh()->status)->toBe(CoachingStatus::Cancelled);
});

test('assigned teacher and picket teacher permissions and picket manual/late reason flows work', function () {
    $teacher = createUserWithRole(UserRole::Teacher);
    $picket = createUserWithRole(UserRole::PicketTeacher);
    $parent = createUserWithRole(UserRole::Parent);

    [$assignedClass, $assignedStudent] = createClassroomWithStudent(null, '2A');
    [, $unassignedStudent] = createClassroomWithStudent(null, '2B');
    $teacher->assignedClassrooms()->attach($assignedClass->id);

    $today = now('Asia/Jakarta')->toDateString();

    $this->actingAs($teacher)
        ->post(route('teacher.attendance.excused'), [
            'student_id' => $assignedStudent->id,
            'date' => $today,
            'status' => AttendanceStatus::Excused->value,
            'notes' => 'Lomba antar sekolah',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($teacher)
        ->post(route('teacher.attendance.excused'), [
            'student_id' => $unassignedStudent->id,
            'date' => $today,
            'status' => AttendanceStatus::Sick->value,
            'notes' => 'Sakit',
        ])
        ->assertForbidden();

    // Picket teacher monitoring, manual input, and late reason
    $this->actingAs($picket)->get(route('picket.today'))->assertOk();
    $this->actingAs($parent)->get(route('picket.today'))->assertForbidden();

    $this->actingAs($picket)
        ->post(route('picket.attendance.manual'), [
            'student_id' => $unassignedStudent->id,
            'date' => $today,
            'status' => AttendanceStatus::Late->value,
            'check_in_at' => '07:20',
            'notes' => 'Kartu tertinggal',
        ])
        ->assertSessionHasNoErrors();

    $att = Attendance::query()
        ->where('student_id', $unassignedStudent->id)
        ->whereDate('date', $today)
        ->firstOrFail();

    expect($att->is_status_locked)->toBeTrue()
        ->and($att->is_check_in_locked)->toBeTrue();

    $this->actingAs($picket)
        ->patch(route('picket.attendance.late-reason', $att), [
            'late_reason_type' => LateReasonType::Traffic->value,
            'late_reason_note' => 'Macet di jalan raya',
        ])
        ->assertSessionHasNoErrors();

    expect($att->fresh()->late_reason_type)->toBe(LateReasonType::Traffic);
});
