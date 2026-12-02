<?php

use App\Actions\ParentAuth\IssueStudentActivationCodeAction;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TapLog;
use App\Models\User;
use Database\Seeders\LoadTestSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createPhase1CAdmin(): User
{
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(UserRole::Admin->value);

    return $admin;
}

test('admin can issue single and classroom excel activation codes', function () {
    $admin = createPhase1CAdmin();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'grade_level' => 3, 'name' => '3C']);
    $student = Student::factory()->create(['nis' => '001234', 'birth_date' => '2017-05-14']);
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->post(route('admin.students.activation-code', $student))
        ->assertRedirect();

    $issued = $response->getSession()->get('issued_activation');
    expect($issued['code'])->toHaveLength(8);

    $student->refresh();
    expect($student->activation_code_hash)->not->toBeNull()
        ->and(Hash::check($issued['code'], $student->activation_code_hash))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.classrooms.activation-codes.export', $classroom))
        ->assertOk();
});

test('parent activation is single-use, generic on error, prevents second family account, and rate limited', function () {
    $admin = createPhase1CAdmin();
    $student = Student::factory()->create(['nis' => '005555', 'birth_date' => '2017-03-10']);

    $issued = app(IssueStudentActivationCodeAction::class)->execute($student);

    // Wrong birth date returns same generic error as wrong code
    $wrongBirth = $this->post(route('parent.activate.store'), [
        'nis' => '005555',
        'birth_date' => '2016-01-01',
        'activation_code' => $issued['code'],
        'parent_name' => 'Ibu Amina',
        'pin' => '123456',
        'pin_confirmation' => '123456',
    ])->assertSessionHasErrors('activation');

    $wrongCode = $this->post(route('parent.activate.store'), [
        'nis' => '005555',
        'birth_date' => '2017-03-10',
        'activation_code' => 'WRONGCOD',
        'parent_name' => 'Ibu Amina',
        'pin' => '123456',
        'pin_confirmation' => '123456',
    ])->assertSessionHasErrors('activation');

    expect($wrongBirth->getSession()->get('errors')->first('activation'))
        ->toBe($wrongCode->getSession()->get('errors')->first('activation'));

    // Valid activation creates parent without email and burns code
    $this->post(route('parent.activate.store'), [
        'nis' => '005555',
        'birth_date' => '2017-03-10',
        'activation_code' => $issued['code'],
        'parent_name' => 'Ibu Amina',
        'pin' => '123456',
        'pin_confirmation' => '123456',
    ])->assertRedirect(route('parent.children.index'));

    $student->refresh();
    $parent = User::query()->where('name', 'Ibu Amina')->firstOrFail();

    expect($parent->email)->toBeNull()
        ->and($parent->hasRole(UserRole::Parent->value))->toBeTrue()
        ->and($student->activation_code_hash)->toBeNull()
        ->and($parent->children()->pluck('students.id')->all())->toBe([$student->id]);

    $this->post(route('logout'));

    // Even if admin re-issues a code, linked student cannot create a second family account
    $reissued = app(IssueStudentActivationCodeAction::class)->execute($student);
    $this->post(route('parent.activate.store'), [
        'nis' => '005555',
        'birth_date' => '2017-03-10',
        'activation_code' => $reissued['code'],
        'parent_name' => 'Ayah Lain',
        'pin' => '654321',
        'pin_confirmation' => '654321',
    ])->assertSessionHasErrors('activation');

    // Database UNIQUE(student_id) constraint also blocks second family link
    $otherUser = User::factory()->withoutEmail()->create();
    expect(fn () => DB::table('parent_student')->insert([
        'user_id' => $otherUser->id,
        'student_id' => $student->id,
        'relationship' => 'Orang Tua',
    ]))->toThrow(UniqueConstraintViolationException::class);

    // Rate limit blocks after 5 attempts per IP + NIS
    $rateLimitedStudent = Student::factory()->create(['nis' => '009988']);
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('parent.activate.store'), [
            'nis' => $rateLimitedStudent->nis,
            'birth_date' => '2017-01-01',
            'activation_code' => 'BADCODE1',
            'parent_name' => 'Test',
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])->assertSessionHasErrors('activation');
    }
    $this->post(route('parent.activate.store'), [
        'nis' => $rateLimitedStudent->nis,
        'birth_date' => '2017-01-01',
        'activation_code' => 'BADCODE1',
        'parent_name' => 'Test',
        'pin' => '123456',
        'pin_confirmation' => '123456',
    ])->assertStatus(429);
});

test('parent can login with pin, link second child, lock after 5 failures, and be reset by admin', function () {
    $admin = createPhase1CAdmin();
    $child1 = Student::factory()->create(['nis' => '007701', 'birth_date' => '2016-04-01']);
    $child2 = Student::factory()->create(['nis' => '007702', 'birth_date' => '2018-09-12']);

    $code1 = app(IssueStudentActivationCodeAction::class)->execute($child1);
    $code2 = app(IssueStudentActivationCodeAction::class)->execute($child2);

    $this->post(route('parent.activate.store'), [
        'nis' => '007701',
        'birth_date' => '2016-04-01',
        'activation_code' => $code1['code'],
        'parent_name' => 'Bapak Hasan',
        'pin' => '112233',
        'pin_confirmation' => '112233',
    ])->assertRedirect(route('parent.children.index'));

    $parent = User::query()->where('name', 'Bapak Hasan')->firstOrFail();

    // Link second child to same family account
    $this->actingAs($parent)
        ->post(route('parent.children.link.store'), [
            'nis' => '007702',
            'birth_date' => '2018-09-12',
            'activation_code' => $code2['code'],
        ])
        ->assertRedirect(route('parent.children.index'));

    expect($parent->children()->count())->toBe(2);

    $this->post(route('logout'));

    // 5 failed PIN attempts lock the account for 15 minutes
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('parent.login.store'), [
            'nis' => '007702',
            'pin' => '999999',
        ])->assertSessionHasErrors('nis');
    }

    $parent->refresh();
    expect($parent->pin_failed_attempts)->toBe(5)
        ->and($parent->pin_locked_until)->not->toBeNull();

    // Even correct PIN is rejected while locked
    $this->post(route('parent.login.store'), [
        'nis' => '007702',
        'pin' => '112233',
    ])->assertSessionHasErrors('nis');

    // Admin resets PIN and clears lockout
    $resetResponse = $this->actingAs($admin)
        ->post(route('admin.parents.reset-pin', $parent))
        ->assertRedirect();

    $newPin = $resetResponse->getSession()->get('issued_pin')['pin'];
    $this->post(route('logout'));

    $this->post(route('parent.login.store'), [
        'nis' => '007702',
        'pin' => $newPin,
    ])->assertRedirect(route('parent.children.index'));

    $this->assertAuthenticatedAs($parent);
});

test('load test seeder blocks production and seeds 1000 students with 3 months data on testing', function () {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(LoadTestSeeder::class)->run())->toThrow(RuntimeException::class);

    app()->detectEnvironment(fn () => 'testing');
    $this->seed(LoadTestSeeder::class);

    expect(Student::query()->where('nis', 'like', 'LT%')->count())->toBe(1000)
        ->and(Attendance::query()->count())->toBeGreaterThan(50000)
        ->and(TapLog::query()->count())->toBeGreaterThan(50000);
});
