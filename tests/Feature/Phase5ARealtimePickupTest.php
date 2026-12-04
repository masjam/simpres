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
use App\Models\KioskDevice;
use App\Models\PickupRequest;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

function setupParentWithTwoChildren(): array
{
    test()->seed(RolePermissionSeeder::class);

    $parent = User::factory()->create(['is_active' => true, 'pin_hash' => '123456']);
    $parent->assignRole(UserRole::Parent->value);

    $otherParent = User::factory()->create(['is_active' => true, 'pin_hash' => '123456']);
    $otherParent->assignRole(UserRole::Parent->value);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 3,
        'name' => '3A',
    ]);

    $childA = Student::factory()->create([
        'nis' => '009001',
        'name' => 'Muhammad Afnan',
        'nickname' => 'Afnan',
        'pronunciation_name' => 'Afnan',
    ]);
    $childB = Student::factory()->create(['nis' => '009002', 'name' => 'Siti Zahra', 'nickname' => 'Zahra']);
    $unlinkedChild = Student::factory()->create(['nis' => '009003', 'name' => 'Anak Lain', 'nickname' => 'Lain']);

    foreach ([$childA, $childB, $unlinkedChild] as $student) {
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);
    }

    $parent->children()->attach($childA->id, ['relationship' => 'ayah']);
    $parent->children()->attach($childB->id, ['relationship' => 'ayah']);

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

    return [$parent, $otherParent, $childA, $childB, $unlinkedChild, $classroom];
}

test('pickup active window enforces 30 minutes before dismissal, blocks holidays and unscheduled Saturdays', function () {
    [$parent, , $childA] = setupParentWithTwoChildren();

    // Too early: 11:29 (31 minutes before 12:00)
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:29:00', 'Asia/Jakarta'));
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasErrors('pickup');

    // Holiday on Monday -> blocked
    Holiday::query()->create(['date' => '2026-12-07', 'name' => 'Libur Sekolah', 'grade_level' => null]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta'));
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasErrors('pickup');

    // Unscheduled Saturday (2026-12-12) -> blocked
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 11:45:00', 'Asia/Jakarta'));
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasErrors('pickup');

    CarbonImmutable::setTestNow();
});

test('pickup rejects unlinked students, other parents, and sick/excused/absent students with friendly message', function () {
    [$parent, $otherParent, $childA, , $unlinkedChild, $classroom] = setupParentWithTwoChildren();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:40:00', 'Asia/Jakarta'));

    // Unlinked child -> 403
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $unlinkedChild))
        ->assertForbidden();

    // Other parent -> 403
    $this->actingAs($otherParent)
        ->post(route('parent.children.pickup', $childA))
        ->assertForbidden();

    // Sick / Excused / Absent -> friendly validation message
    foreach ([AttendanceStatus::Sick, AttendanceStatus::Excused, AttendanceStatus::Absent] as $status) {
        Attendance::query()->updateOrCreate(
            ['student_id' => $childA->id, 'date' => '2026-12-07'],
            [
                'classroom_id' => $classroom->id,
                'status' => $status->value,
                'counts_toward_attendance' => true,
                'source' => AttendanceSource::Manual->value,
            ],
        );

        $this->actingAs($parent)
            ->post(route('parent.children.pickup', $childA))
            ->assertSessionHasErrors('pickup');
    }

    CarbonImmutable::setTestNow();
});

test('pickup isolates per child, prevents rapid double press, and enforces 15-minute cooldown', function () {
    [$parent, , $childA, $childB] = setupParentWithTwoChildren();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:35:00', 'Asia/Jakarta'));

    // Child A first press succeeds
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasNoErrors();

    // Rapid second press on Child A fails & does not create a second row
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasErrors('pickup');

    expect(PickupRequest::query()->where('student_id', $childA->id)->count())->toBe(1);

    // Child B is completely isolated and succeeds immediately
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childB))
        ->assertSessionHasNoErrors();

    expect(PickupRequest::query()->where('student_id', $childB->id)->count())->toBe(1);

    // Cancel Child A's request, then try again within 15 minutes (11:45) -> blocked by cooldown
    $pickupA = PickupRequest::query()->where('student_id', $childA->id)->firstOrFail();
    $pickupA->update(['status' => PickupStatus::Cancelled->value]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta'));
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasErrors('pickup');

    // After 15 minutes (11:51) -> allowed
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:51:00', 'Asia/Jakarta'));
    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasNoErrors();

    expect(PickupRequest::query()->where('student_id', $childA->id)->count())->toBe(2);

    CarbonImmutable::setTestNow();
});

test('kiosk pickups endpoint requires kiosk.auth and omits sensitive student/parent data', function () {
    [$parent, , $childA] = setupParentWithTwoChildren();

    $this->getJson('/api/kiosk/pickups')->assertUnauthorized();

    $token = Str::random(40);
    KioskDevice::query()->create([
        'name' => 'Kiosk Gerbang',
        'location' => 'Gerbang',
        'token_hash' => hash('sha256', $token),
        'is_active' => true,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:40:00', 'Asia/Jakarta'));

    $this->actingAs($parent)
        ->post(route('parent.children.pickup', $childA))
        ->assertSessionHasNoErrors();

    $res = $this->withHeader('X-Kiosk-Token', $token)
        ->getJson('/api/kiosk/pickups')
        ->assertOk();

    $item = $res->json('pickups.0');
    expect($item)->toHaveKeys(['id', 'nickname', 'classroom_name', 'status'])
        ->and($item['nickname'])->toBe('Afnan')
        ->and($item['classroom_name'])->toBe('3A')
        ->and($item)->not->toHaveKeys(['nis', 'student_id', 'parent_id', 'parent_name', 'phone']);

    CarbonImmutable::setTestNow();
});

test('picket teacher can list pickups, confirm idempotently, and cancel pickup requests', function () {
    [$parent, , $childA, $childB] = setupParentWithTwoChildren();

    $picket = User::factory()->create(['is_active' => true]);
    $picket->assignRole(UserRole::PicketTeacher->value);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 11:40:00', 'Asia/Jakarta'));

    $this->actingAs($parent)->post(route('parent.children.pickup', $childA))->assertSessionHasNoErrors();
    $this->actingAs($parent)->post(route('parent.children.pickup', $childB))->assertSessionHasNoErrors();

    $pickupA = PickupRequest::query()->where('student_id', $childA->id)->firstOrFail();
    $pickupB = PickupRequest::query()->where('student_id', $childB->id)->firstOrFail();

    $this->actingAs($parent)->get(route('picket.pickups.index'))->assertForbidden();
    $this->actingAs($picket)->get(route('picket.pickups.index'))->assertOk();

    // Idempotent confirm
    $this->actingAs($picket)->patch(route('picket.pickups.confirm', $pickupA))->assertSessionHasNoErrors();
    $firstPickedUpAt = $pickupA->fresh()->picked_up_at;

    $this->actingAs($picket)->patch(route('picket.pickups.confirm', $pickupA))->assertSessionHasNoErrors();
    expect($pickupA->fresh()->status)->toBe(PickupStatus::PickedUp)
        ->and($pickupA->fresh()->picked_up_at->equalTo($firstPickedUpAt))->toBeTrue();

    // Cancel
    $this->actingAs($picket)->patch(route('picket.pickups.cancel', $pickupB))->assertSessionHasNoErrors();
    expect($pickupB->fresh()->status)->toBe(PickupStatus::Cancelled);

    CarbonImmutable::setTestNow();
});
