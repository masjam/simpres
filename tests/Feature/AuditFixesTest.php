<?php

use App\Actions\Kiosk\RecordKioskTapAction;
use App\Actions\ParentAuth\AuthenticateParentWithPinAction;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\KioskDevice;
use App\Models\RfidCard;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TapLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

test('kiosk verify-pin accepts picket teacher pin and enforces rate limit', function () {
    $this->seed(RolePermissionSeeder::class);

    $token = Str::random(40);
    KioskDevice::query()->create([
        'name' => 'Gerbang Utama',
        'location' => 'Lobby',
        'token_hash' => hash('sha256', $token),
        'is_active' => true,
    ]);

    $picket = User::factory()->create([
        'is_active' => true,
        'pin_hash' => Hash::make('654321'),
    ]);
    $picket->assignRole(UserRole::PicketTeacher->value);

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson(route('api.kiosk.verify-pin'), ['pin' => '654321'])
        ->assertOk()
        ->assertJson(['valid' => true]);

    for ($i = 0; $i < 9; $i++) {
        $this->withHeader('X-Kiosk-Token', $token)
            ->postJson(route('api.kiosk.verify-pin'), ['pin' => '000000'])
            ->assertStatus(422);
    }

    $this->withHeader('X-Kiosk-Token', $token)
        ->postJson(route('api.kiosk.verify-pin'), ['pin' => '000000'])
        ->assertStatus(429);
});

test('kiosk auth middleware throttles last_seen_at writes within 60 seconds', function () {
    $token = Str::random(40);
    $initialSeen = now()->subSeconds(10);

    $device = KioskDevice::query()->create([
        'name' => 'Gerbang 2',
        'location' => 'Timur',
        'token_hash' => hash('sha256', $token),
        'is_active' => true,
        'last_seen_at' => $initialSeen,
    ]);

    $this->withHeader('X-Kiosk-Token', $token)
        ->getJson(route('api.kiosk.pickups'))
        ->assertOk();

    expect($device->fresh()->last_seen_at->timestamp)->toBe($initialSeen->timestamp);

    $device->forceFill(['last_seen_at' => now()->subMinutes(2)])->saveQuietly();

    $this->withHeader('X-Kiosk-Token', $token)
        ->getJson(route('api.kiosk.pickups'))
        ->assertOk();

    expect($device->fresh()->last_seen_at->gt(now()->subSeconds(10)))->toBeTrue();
});

test('parent pin lockout resets failed attempts counter after lockout expires', function () {
    $this->seed(RolePermissionSeeder::class);

    $parent = User::factory()->create([
        'is_active' => true,
        'pin_hash' => '123456',
        'pin_failed_attempts' => 5,
        'pin_locked_until' => now()->subMinute(),
    ]);
    $parent->assignRole(UserRole::Parent->value);

    $student = Student::factory()->create(['nis' => '009991']);
    $parent->children()->attach($student->id, ['relationship' => 'ibu']);

    $action = app(AuthenticateParentWithPinAction::class);

    expect(fn () => $action->execute('009991', '000000'))
        ->toThrow(ValidationException::class, 'NIS atau PIN tidak sesuai.');

    $fresh = $parent->fresh();
    expect($fresh->pin_failed_attempts)->toBe(1)
        ->and($fresh->pin_locked_until)->toBeNull();
});

test('record kiosk tap action replays idempotently for duplicate uuid', function () {
    $this->seed(RolePermissionSeeder::class);

    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create(['academic_year_id' => $year->id, 'grade_level' => 1]);
    $student = Student::factory()->create(['nis' => '009992']);
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'is_active' => true,
    ]);
    RfidCard::query()->create([
        'student_id' => $student->id,
        'uid' => 'UID-AUDIT-01',
        'status' => 'active',
        'issued_at' => now(),
    ]);
    $device = KioskDevice::query()->create([
        'name' => 'Kiosk Audit',
        'location' => 'Depan',
        'token_hash' => hash('sha256', Str::random(40)),
        'is_active' => true,
    ]);

    $uuid = (string) Str::uuid();
    $payload = [
        'uuid' => $uuid,
        'uid' => 'UID-AUDIT-01',
        'tapped_at' => CarbonImmutable::parse('2026-12-07 06:45:00', 'Asia/Jakarta')->toIso8601String(),
    ];

    $action = app(RecordKioskTapAction::class);
    $first = $action->execute($device, $payload);
    $second = $action->execute($device, $payload);

    expect($first['uuid'])->toBe($uuid)
        ->and($second['uuid'])->toBe($uuid)
        ->and(TapLog::query()->where('uuid', $uuid)->count())->toBe(1);
});
