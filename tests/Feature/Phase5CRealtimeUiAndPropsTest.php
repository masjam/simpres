<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\PickupStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\Classroom;
use App\Models\Holiday;
use App\Models\PickupRequest;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function setupParentChildrenPropsScenario(): array
{
    test()->seed(RolePermissionSeeder::class);

    $parent = User::factory()->create(['is_active' => true, 'pin_hash' => '123456']);
    $parent->assignRole(UserRole::Parent->value);

    $picket = User::factory()->create(['is_active' => true]);
    $picket->assignRole(UserRole::PicketTeacher->value);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 3,
        'name' => '3A',
    ]);

    $childEligible = Student::factory()->create([
        'nis' => '009101',
        'name' => 'Ahmad eligible',
        'nickname' => 'Ahmad',
    ]);
    $childSick = Student::factory()->create([
        'nis' => '009102',
        'name' => 'Budi Sakit',
        'nickname' => 'Budi',
    ]);
    $childCalled = Student::factory()->create([
        'nis' => '009103',
        'name' => 'Citra Dipanggil',
        'nickname' => 'Citra',
    ]);

    foreach ([$childEligible, $childSick, $childCalled] as $student) {
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);
        $parent->children()->attach($student->id, ['relationship' => 'ayah']);
    }

    AttendanceSchedule::query()->create([
        'day_of_week' => 1, // Monday 2026-12-07
        'grade_level' => 3,
        'check_in_start' => '06:00:00',
        'on_time_until' => '07:00:00',
        'late_tolerance_minutes' => 5,
        'check_out_start' => '12:00:00',
        'check_out_end' => '13:00:00',
        'is_active' => true,
    ]);

    SchoolSetting::current()->update([
        'pickup_open_minutes_before_dismissal' => 30,
        'pickup_cooldown_minutes' => 15,
    ]);

    return [$parent, $picket, $classroom, $childEligible, $childSick, $childCalled];
}

test('my-children page exposes today attendance, latest pickup, and isolated pickup eligibility per child', function () {
    [$parent, , $classroom, $childEligible, $childSick, $childCalled] = setupParentChildrenPropsScenario();

    $now = CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($now);

    Attendance::query()->create([
        'student_id' => $childSick->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Sick,
        'source' => AttendanceSource::Manual,
    ]);

    Attendance::query()->create([
        'student_id' => $childCalled->id,
        'classroom_id' => $classroom->id,
        'date' => '2026-12-07',
        'status' => AttendanceStatus::Present,
        'check_in_at' => $now->setTime(6, 45),
        'source' => AttendanceSource::Kiosk,
    ]);

    PickupRequest::query()->create([
        'student_id' => $childCalled->id,
        'parent_id' => $parent->id,
        'status' => PickupStatus::Called,
        'requested_at' => $now->subMinutes(3),
    ]);

    $this->actingAs($parent)
        ->get(route('parent.children.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Parent/Children/Index')
            ->has('children', 3)
            ->where('children.0.id', $childEligible->id)
            ->where('children.0.today_attendance.status', null)
            ->where('children.0.today_attendance.status_label', 'Belum hadir')
            ->where('children.0.latest_pickup', null)
            ->where('children.0.pickup_eligibility.can_request', true)
            ->where('children.1.id', $childSick->id)
            ->where('children.1.today_attendance.status', AttendanceStatus::Sick->value)
            ->where('children.1.pickup_eligibility.can_request', false)
            ->where('children.2.id', $childCalled->id)
            ->where('children.2.today_attendance.status', AttendanceStatus::Present->value)
            ->where('children.2.latest_pickup.status', PickupStatus::Called->value)
            ->where('children.2.pickup_eligibility.can_request', false)
        );
});

test('my-children page disables pickup eligibility on holidays', function () {
    [$parent, , , $childEligible] = setupParentChildrenPropsScenario();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta'));

    Holiday::query()->create([
        'date' => '2026-12-07',
        'name' => 'Libur Sekolah',
        'is_national' => false,
    ]);

    $this->actingAs($parent)
        ->get(route('parent.children.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Parent/Children/Index')
            ->where('children.0.id', $childEligible->id)
            ->where('children.0.pickup_eligibility.can_request', false)
        );
});

test('picket pickups page renders expected Inertia props for picket teacher', function () {
    [$parent, $picket, , $childEligible] = setupParentChildrenPropsScenario();

    $now = CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta');
    CarbonImmutable::setTestNow($now);

    PickupRequest::query()->create([
        'student_id' => $childEligible->id,
        'parent_id' => $parent->id,
        'status' => PickupStatus::Called,
        'requested_at' => $now,
    ]);

    $this->actingAs($picket)
        ->get(route('picket.pickups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Picket/Pickups')
            ->where('today', '2026-12-07')
            ->has('pickups.data', 1)
            ->has('statusOptions')
        );
});
