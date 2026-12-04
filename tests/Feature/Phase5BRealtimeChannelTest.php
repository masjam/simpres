<?php

use App\Actions\Pickup\CancelPickupAction;
use App\Actions\Pickup\ConfirmPickupAction;
use App\Actions\Pickup\RequestPickupAction;
use App\Enums\UserRole;
use App\Events\PickupCalled;
use App\Events\PickupConfirmed;
use App\Models\AcademicYear;
use App\Models\AttendanceSchedule;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

function setupChannelTestData(): array
{
    test()->seed(RolePermissionSeeder::class);

    $parent = User::factory()->create(['is_active' => true, 'pin_hash' => '123456']);
    $parent->assignRole(UserRole::Parent->value);

    $parentWithoutChildren = User::factory()->create(['is_active' => true, 'pin_hash' => '123456']);
    $parentWithoutChildren->assignRole(UserRole::Parent->value);

    $picket = User::factory()->create(['is_active' => true]);
    $picket->assignRole(UserRole::PicketTeacher->value);

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(UserRole::Teacher->value);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'academic_year_id' => $year->id,
        'grade_level' => 3,
        'name' => '3B',
    ]);

    $student = Student::factory()->create([
        'nis' => '008801',
        'name' => 'Ahmad Fajar',
        'nickname' => 'Fajar',
        'pronunciation_name' => 'Fajar',
    ]);

    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);

    $parent->children()->attach($student->id, ['relationship' => 'ayah']);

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

    return [$parent, $parentWithoutChildren, $picket, $teacher, $student];
}

test('broadcast channels authorize linked parents and picket staff only', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    Broadcast::forgetDrivers();
    require base_path('routes/channels.php');

    [$parent, $parentWithoutChildren, $picket, $teacher] = setupChannelTestData();

    // parent.{userId}
    $this->actingAs($parent)
        ->postJson('/broadcasting/auth', ['channel_name' => "private-parent.{$parent->id}", 'socket_id' => '123.456'])
        ->assertOk();

    $this->actingAs($parentWithoutChildren)
        ->postJson('/broadcasting/auth', ['channel_name' => "private-parent.{$parentWithoutChildren->id}", 'socket_id' => '123.456'])
        ->assertForbidden();

    $this->actingAs($parentWithoutChildren)
        ->postJson('/broadcasting/auth', ['channel_name' => "private-parent.{$parent->id}", 'socket_id' => '123.456'])
        ->assertForbidden();

    $this->actingAs($picket)
        ->postJson('/broadcasting/auth', ['channel_name' => "private-parent.{$parent->id}", 'socket_id' => '123.456'])
        ->assertForbidden();

    // school.pickups
    $this->actingAs($picket)
        ->postJson('/broadcasting/auth', ['channel_name' => 'private-school.pickups', 'socket_id' => '123.456'])
        ->assertOk();

    $this->actingAs($parent)
        ->postJson('/broadcasting/auth', ['channel_name' => 'private-school.pickups', 'socket_id' => '123.456'])
        ->assertForbidden();

    $this->actingAs($teacher)
        ->postJson('/broadcasting/auth', ['channel_name' => 'private-school.pickups', 'socket_id' => '123.456'])
        ->assertForbidden();
});

test('PickupCalled and PickupConfirmed dispatch after commit with non-sensitive payload and idempotent confirm', function () {
    [$parent, , $picket, , $student] = setupChannelTestData();

    Event::fake([PickupCalled::class, PickupConfirmed::class]);

    $activeTime = CarbonImmutable::parse('2026-12-07 11:45:00', 'Asia/Jakarta');

    // Rolled-back outer transaction must NOT dispatch PickupCalled
    try {
        DB::transaction(function () use ($parent, $student, $activeTime): void {
            app(RequestPickupAction::class)->execute($parent, $student, $activeTime);
            throw new RuntimeException('Force rollback');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(PickupCalled::class);

    // Committed transaction dispatches PickupCalled with sanitized payload
    $pickup = app(RequestPickupAction::class)->execute($parent, $student, $activeTime);

    Event::assertDispatched(PickupCalled::class, function (PickupCalled $event) use ($parent): bool {
        $payload = $event->broadcastWith();
        $channels = collect($event->broadcastOn())->map(fn ($c) => $c->name)->all();

        return $payload['nickname'] === 'Fajar'
            && $payload['classroom_name'] === '3B'
            && $payload['status'] === 'called'
            && ! array_key_exists('nis', $payload)
            && ! array_key_exists('parent_id', $payload)
            && in_array('private-school.pickups', $channels, true)
            && in_array("private-parent.{$parent->id}", $channels, true);
    });

    // Idempotent confirm dispatches PickupConfirmed only on initial transition
    app(ConfirmPickupAction::class)->execute($picket, $pickup);
    app(ConfirmPickupAction::class)->execute($picket, $pickup);

    Event::assertDispatchedTimes(PickupConfirmed::class, 1);

    // Separate pickup cancelled also dispatches PickupConfirmed
    CarbonImmutable::setTestNow($activeTime->addMinutes(20));
    $pickup2 = app(RequestPickupAction::class)->execute($parent, $student, $activeTime->addMinutes(20));
    app(CancelPickupAction::class)->execute($picket, $pickup2);

    Event::assertDispatchedTimes(PickupConfirmed::class, 2);
    CarbonImmutable::setTestNow();
});
