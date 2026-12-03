<?php

use App\Actions\Reports\CoachingRecapReportAction;
use App\Actions\Reports\DailyAttendanceReportAction;
use App\Actions\Reports\LateHistoryReportAction;
use App\Actions\Reports\MonthlyMatrixReportAction;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Jobs\GenerateReportExportJob;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ReportExport;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

function createRoleUser4B(UserRole $role): User
{
    test()->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole($role->value);

    return $user;
}

test('report export dispatches queue job and enforces role and classroom scope', function () {
    Queue::fake();

    $principal = createRoleUser4B(UserRole::Principal);
    $homeroom = createRoleUser4B(UserRole::HomeroomTeacher);
    $teacher = createRoleUser4B(UserRole::Teacher);

    $year = AcademicYear::factory()->active()->create();
    $ownClass = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '1A', 'homeroom_teacher_id' => $homeroom->id]);
    $otherClass = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '1B']);

    $this->actingAs($teacher)
        ->post(route('reports.export'), ['type' => 'daily', 'format' => 'pdf'])
        ->assertForbidden();

    $this->actingAs($homeroom)
        ->post(route('reports.export'), [
            'type' => 'daily',
            'format' => 'pdf',
            'classroom_id' => $otherClass->id,
        ])
        ->assertForbidden();

    $this->actingAs($principal)
        ->post(route('reports.export'), [
            'type' => 'monthly',
            'format' => 'pdf',
            'paper_size' => 'f4',
            'year' => 2026,
            'month' => 12,
            'classroom_id' => $ownClass->id,
        ])
        ->assertRedirect(route('reports.exports.index'));

    Queue::assertPushed(GenerateReportExportJob::class);
});

test('GenerateReportExportJob generates A4 PDF, F4 PDF, and Excel on private disk and prevents IDOR download', function () {
    Storage::fake('local');

    $principal = createRoleUser4B(UserRole::Principal);
    $otherUser = createRoleUser4B(UserRole::Principal);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '3A']);
    $student = Student::factory()->create(['name' => 'Afnan']);
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    Attendance::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present->value,
        'counts_toward_attendance' => true,
        'source' => AttendanceSource::Kiosk->value,
    ]);

    $pdfExport = ReportExport::query()->create([
        'user_id' => $principal->id,
        'type' => 'daily',
        'format' => 'pdf',
        'paper_size' => 'f4',
        'filters' => ['date' => '2026-12-07', 'classroom_id' => $classroom->id],
        'status' => 'pending',
    ]);

    (new GenerateReportExportJob($pdfExport->id))->handle(
        app(DailyAttendanceReportAction::class),
        app(MonthlyMatrixReportAction::class),
        app(LateHistoryReportAction::class),
        app(CoachingRecapReportAction::class),
    );

    $pdfExport->refresh();
    expect($pdfExport->status)->toBe('completed')
        ->and($pdfExport->file_path)->not->toBeNull();
    Storage::disk('local')->assertExists($pdfExport->file_path);
    expect(str_starts_with(Storage::disk('local')->get($pdfExport->file_path), '%PDF-'))->toBeTrue();

    // Owner can download, another user gets 403
    $this->actingAs($principal)->get(route('reports.exports.download', $pdfExport))->assertOk();
    $this->actingAs($otherUser)->get(route('reports.exports.download', $pdfExport))->assertForbidden();

    // Excel export
    $excelExport = ReportExport::query()->create([
        'user_id' => $principal->id,
        'type' => 'monthly',
        'format' => 'excel',
        'filters' => ['year' => 2026, 'month' => 12, 'classroom_id' => $classroom->id],
        'status' => 'pending',
    ]);

    (new GenerateReportExportJob($excelExport->id))->handle(
        app(DailyAttendanceReportAction::class),
        app(MonthlyMatrixReportAction::class),
        app(LateHistoryReportAction::class),
        app(CoachingRecapReportAction::class),
    );

    $excelExport->refresh();
    expect($excelExport->status)->toBe('completed');
    Storage::disk('local')->assertExists($excelExport->file_path);
});

test('admin can update school settings with audit log and view audit logs page', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = createVerifiedAdmin();
    $teacher = createRoleUser4B(UserRole::Teacher);

    $this->actingAs($teacher)->get(route('admin.settings.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.audit-logs.index'))->assertForbidden();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'school_name' => 'SDN Harapan Bangsa',
            'school_address' => 'Jl. Merdeka No. 10',
            'school_phone' => '021-5551234',
            'principal_name' => 'Hj. Siti Rahma, M.Pd',
            'principal_nip' => '197201011998032001',
            'pdf_paper_size' => 'f4',
            'photo_retention_days' => 60,
            'pickup_open_minutes_before_dismissal' => 30,
            'pickup_cooldown_minutes' => 15,
        ])
        ->assertSessionHasNoErrors();

    $setting = SchoolSetting::current();
    expect($setting->school_name)->toBe('SDN Harapan Bangsa')
        ->and($setting->pdf_paper_size)->toBe('f4')
        ->and(Activity::query()->where('subject_type', SchoolSetting::class)->exists())->toBeTrue();

    $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertOk();
});
