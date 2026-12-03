<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createVerifiedAdmin(): User
{
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(UserRole::Admin->value);

    return $admin;
}

test('non-admin users cannot access phase 1A admin routes', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole(UserRole::Teacher->value);

    $this->actingAs($teacher)->get(route('admin.academic-years.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.semesters.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.classrooms.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.teachers.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.students.index'))->assertForbidden();
});

test('admin can manage and atomically activate academic years and semesters', function () {
    $admin = createVerifiedAdmin();

    $year1 = AcademicYear::factory()->active()->create(['name' => '2025/2026']);
    $year2 = AcademicYear::factory()->create(['name' => '2026/2027']);

    $this->actingAs($admin)
        ->post(route('admin.academic-years.activate', $year2))
        ->assertRedirect(route('admin.academic-years.index'));

    expect($year1->refresh()->is_active)->toBeFalse()
        ->and($year2->refresh()->is_active)->toBeTrue();

    $sem1 = Semester::factory()->create(['academic_year_id' => $year2->id, 'number' => 1, 'is_active' => true]);
    $sem2 = Semester::factory()->create(['academic_year_id' => $year2->id, 'number' => 2, 'is_active' => false]);

    $this->actingAs($admin)
        ->post(route('admin.semesters.activate', $sem2))
        ->assertRedirect(route('admin.semesters.index'));

    expect($sem1->refresh()->is_active)->toBeFalse()
        ->and($sem2->refresh()->is_active)->toBeTrue();
});

test('admin can create teachers with roles and classrooms with homeroom teacher', function () {
    $admin = createVerifiedAdmin();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 3,
        'name' => '3C',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.teachers.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@sim.test',
            'phone' => '08123456789',
            'password' => 'Password123!',
            'is_active' => true,
            'roles' => [UserRole::HomeroomTeacher->value, UserRole::Teacher->value],
            'classroom_ids' => [$classroom->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.teachers.index'));

    $teacher = User::query()->where('email', 'budi@sim.test')->firstOrFail();

    expect($teacher->hasRole(UserRole::HomeroomTeacher->value))->toBeTrue()
        ->and($teacher->assignedClassrooms()->pluck('classrooms.id')->all())->toBe([$classroom->id]);

    $this->actingAs($admin)
        ->put(route('admin.classrooms.update', $classroom), [
            'academic_year_id' => $year->id,
            'grade_level' => 3,
            'name' => '3C',
            'homeroom_teacher_id' => $teacher->id,
        ])
        ->assertSessionHasNoErrors();

    expect($classroom->refresh()->homeroom_teacher_id)->toBe($teacher->id);
});

test('admin can download template, preview excel import preserving leading zero, and confirm import', function () {
    $admin = createVerifiedAdmin();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 3,
        'name' => '3C',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.students.import.template'))
        ->assertOk();

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(['nis', 'nisn', 'nama_lengkap', 'nama_panggilan', 'ejaan_pengucapan', 'tanggal_lahir', 'jenis_kelamin', 'kelas', 'uid_rfid'], null, 'A1');
    $sheet->setCellValueExplicit('A2', '001234', DataType::TYPE_STRING);
    $sheet->setCellValueExplicit('B2', '0134567890', DataType::TYPE_STRING);
    $sheet->setCellValue('C2', 'Muhammad Afnan');
    $sheet->setCellValue('D2', 'Afnan');
    $sheet->setCellValue('E2', 'Afnan');
    $sheet->setCellValue('F2', '2017-05-14');
    $sheet->setCellValue('G2', 'L');
    $sheet->setCellValue('H2', '3C');
    $sheet->setCellValueExplicit('I2', '0012345678', DataType::TYPE_STRING);

    $sheet->setCellValueExplicit('A3', '001235', DataType::TYPE_STRING);
    $sheet->setCellValue('C3', 'Siti Aminah');
    $sheet->setCellValue('F3', '2017-06-20');
    $sheet->setCellValue('G3', 'P');
    $sheet->setCellValue('H3', '3C');

    $sheet->setCellValueExplicit('A4', '009999', DataType::TYPE_STRING);
    $sheet->setCellValue('C4', 'Siswa Salah Kelas');
    $sheet->setCellValue('F4', '2017-01-01');
    $sheet->setCellValue('G4', 'P');
    $sheet->setCellValue('H4', '9Z');
    $sheet->setCellValueExplicit('I4', '12345', DataType::TYPE_STRING);

    $tempPath = tempnam(sys_get_temp_dir(), 'stu').'.xlsx';
    (new Xlsx($spreadsheet))->save($tempPath);

    $uploaded = new UploadedFile($tempPath, 'students.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $previewResponse = $this->actingAs($admin)
        ->post(route('admin.students.import.preview'), ['file' => $uploaded])
        ->assertOk();

    $previewData = $previewResponse->viewData('page')['props']['preview'];

    expect($previewData['total_rows'])->toBe(3)
        ->and($previewData['valid_rows'])->toHaveCount(2)
        ->and($previewData['valid_rows'][0]['nis'])->toBe('001234')
        ->and($previewData['valid_rows'][0]['nisn'])->toBe('0134567890')
        ->and($previewData['valid_rows'][0]['rfid_uid'])->toBe('0012345678')
        ->and($previewData['valid_rows'][1]['rfid_uid'])->toBeNull()
        ->and($previewData['errors'])->toHaveCount(1);

    $this->actingAs($admin)
        ->post(route('admin.students.import.store'), ['rows' => $previewData['valid_rows']])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.students.index'));

    $student = Student::query()->where('nis', '001234')->first();
    $studentWithoutCard = Student::query()->where('nis', '001235')->first();
    expect($student)->not->toBeNull()
        ->and($student->nisn)->toBe('0134567890')
        ->and($student->gender)->toBe(Gender::Male)
        ->and($student->activeEnrollment?->classroom_id)->toBe($classroom->id)
        ->and($student->activeRfidCard?->uid)->toBe('0012345678')
        ->and($studentWithoutCard)->not->toBeNull()
        ->and($studentWithoutCard->activeRfidCard)->toBeNull();

    @unlink($tempPath);
});

test('admin can bulk promote and bulk graduate students', function () {
    $admin = createVerifiedAdmin();
    $year1 = AcademicYear::factory()->create(['name' => '2025/2026', 'is_active' => false]);
    $year2 = AcademicYear::factory()->active()->create(['name' => '2026/2027']);

    $class5 = Classroom::factory()->create(['academic_year_id' => $year1->id, 'grade_level' => 5, 'name' => '5A']);
    $class6 = Classroom::factory()->create(['academic_year_id' => $year2->id, 'grade_level' => 6, 'name' => '6A']);

    $student1 = Student::factory()->create();
    $student2 = Student::factory()->create();

    StudentEnrollment::query()->create([
        'student_id' => $student1->id,
        'classroom_id' => $class5->id,
        'academic_year_id' => $year1->id,
        'is_active' => true,
    ]);
    StudentEnrollment::query()->create([
        'student_id' => $student2->id,
        'classroom_id' => $class5->id,
        'academic_year_id' => $year1->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.students.promote.store'), [
            'student_ids' => [$student1->id],
            'graduate' => false,
            'target_classroom_id' => $class6->id,
        ])
        ->assertSessionHasNoErrors();

    expect($student1->activeEnrollment()->first()?->classroom_id)->toBe($class6->id)
        ->and($student1->enrollments()->where('academic_year_id', $year1->id)->first()?->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->post(route('admin.students.promote.store'), [
            'student_ids' => [$student2->id],
            'graduate' => true,
            'target_classroom_id' => null,
        ])
        ->assertSessionHasNoErrors();

    expect($student2->refresh()->status)->toBe(StudentStatus::Graduated)
        ->and($student2->activeEnrollment()->first())->toBeNull();
});

test('students index supports selectable per_page including 10 and all', function () {
    $admin = createVerifiedAdmin();
    Student::factory()->count(14)->create();

    $res10 = $this->actingAs($admin)->get(route('admin.students.index', ['per_page' => 10]))->assertOk();
    $prop10 = $res10->viewData('page')['props']['students'];
    expect($prop10['per_page'])->toBe(10)
        ->and($prop10['data'])->toHaveCount(10);

    $resAll = $this->actingAs($admin)->get(route('admin.students.index', ['per_page' => 'all']))->assertOk();
    $propAll = $resAll->viewData('page')['props']['students'];
    expect($propAll['data'])->toHaveCount(14);
});

test('admin can register, update, and search student rfid card from student crud', function () {
    $admin = createVerifiedAdmin();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'name' => '1A']);

    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'nis' => '005001',
            'name' => 'Budi Santoso',
            'birth_date' => '2018-04-10',
            'gender' => 'L',
            'classroom_id' => $classroom->id,
            'rfid_uid' => '0009998881',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.students.index'));

    $student = Student::query()->where('nis', '005001')->firstOrFail();
    expect($student->activeRfidCard?->uid)->toBe('0009998881');

    // Updating student without rfid_uid keeps existing active card intact
    $this->actingAs($admin)
        ->put(route('admin.students.update', $student), [
            'nis' => '005001',
            'name' => 'Budi Santoso Updated',
            'birth_date' => '2018-04-10',
            'gender' => 'L',
            'classroom_id' => $classroom->id,
            'rfid_uid' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($student->fresh()->activeRfidCard?->uid)->toBe('0009998881');

    // Replacing with a new rfid_uid deactivates old card and activates new card
    $this->actingAs($admin)
        ->put(route('admin.students.update', $student), [
            'nis' => '005001',
            'name' => 'Budi Santoso Updated',
            'birth_date' => '2018-04-10',
            'gender' => 'L',
            'classroom_id' => $classroom->id,
            'rfid_uid' => '0009998882',
        ])
        ->assertSessionHasNoErrors();

    expect($student->fresh()->activeRfidCard?->uid)->toBe('0009998882')
        ->and($student->rfidCards()->where('uid', '0009998881')->value('status')->value)->toBe('inactive');

    // Another student cannot use an active rfid_uid
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'nis' => '005002',
            'name' => 'Sari Dewi',
            'birth_date' => '2018-05-12',
            'gender' => 'P',
            'classroom_id' => $classroom->id,
            'rfid_uid' => '0009998882',
        ])
        ->assertSessionHasErrors('rfid_uid');

    // Searching by RFID UID on students.index returns matching student
    $searchRes = $this->actingAs($admin)
        ->get(route('admin.students.index', ['search' => '0009998882']))
        ->assertOk();
    $rows = $searchRes->viewData('page')['props']['students']['data'];
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['nis'])->toBe('005001');
});
