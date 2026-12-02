<?php

use App\Enums\RfidCardStatus;
use App\Enums\UserRole;
use App\Models\AttendanceSchedule;
use App\Models\Holiday;
use App\Models\KioskDevice;
use App\Models\RfidCard;
use App\Models\SpecialSchedule;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createPhase1BAdmin(): User
{
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(UserRole::Admin->value);

    return $admin;
}

test('non-admin users cannot access phase 1B admin routes', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole(UserRole::Teacher->value);

    $this->actingAs($teacher)->get(route('admin.rfid-cards.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.schedules.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.special-schedules.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.holidays.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.kiosk-devices.index'))->assertForbidden();
});

test('rfid card requires 10 digits preserving leading zero and enforces max 1 active card per student', function () {
    $admin = createPhase1BAdmin();
    $student1 = Student::factory()->create();
    $student2 = Student::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.rfid-cards.store'), [
            'student_id' => $student1->id,
            'uid' => '12345',
        ])
        ->assertSessionHasErrors('uid');

    $this->actingAs($admin)
        ->post(route('admin.rfid-cards.store'), [
            'student_id' => $student1->id,
            'uid' => '0012345678',
        ])
        ->assertSessionHasNoErrors();

    $firstCard = RfidCard::query()->where('uid', '0012345678')->firstOrFail();
    expect($firstCard->status)->toBe(RfidCardStatus::Active)
        ->and($firstCard->uid)->toBe('0012345678');

    // Assigning a new card to the same student deactivates the old one atomically
    $this->actingAs($admin)
        ->post(route('admin.rfid-cards.bulk.store'), [
            'student_id' => $student1->id,
            'uid' => '0098765432',
        ])
        ->assertSessionHasNoErrors();

    $secondCard = RfidCard::query()->where('uid', '0098765432')->firstOrFail();
    expect($firstCard->refresh()->status)->toBe(RfidCardStatus::Inactive)
        ->and($firstCard->deactivated_at)->not->toBeNull()
        ->and($secondCard->status)->toBe(RfidCardStatus::Active);

    // Re-activating the old card deactivates the second card
    $this->actingAs($admin)
        ->patch(route('admin.rfid-cards.status', $firstCard), [
            'status' => RfidCardStatus::Active->value,
        ])
        ->assertSessionHasNoErrors();

    expect($firstCard->refresh()->status)->toBe(RfidCardStatus::Active)
        ->and($secondCard->refresh()->status)->toBe(RfidCardStatus::Inactive);

    // Active card cannot be assigned to another student
    $this->actingAs($admin)
        ->post(route('admin.rfid-cards.store'), [
            'student_id' => $student2->id,
            'uid' => '0012345678',
        ])
        ->assertSessionHasErrors('uid');

    // Database generated column constraint prevents 2 active cards even bypassing actions
    expect(fn () => DB::table('rfid_cards')->insert([
        'uid' => '1111111111',
        'student_id' => $student1->id,
        'status' => RfidCardStatus::Active->value,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('admin can manage regular schedules, special schedules, and holidays with nullable grade level', function () {
    $admin = createPhase1BAdmin();

    $this->actingAs($admin)
        ->post(route('admin.schedules.store'), [
            'day_of_week' => 1,
            'grade_level' => 1,
            'check_in_start' => '06:00',
            'on_time_until' => '07:00',
            'late_tolerance_minutes' => 5,
            'check_out_start' => '11:30',
            'check_out_end' => '12:30',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(AttendanceSchedule::query()->where('day_of_week', 1)->where('grade_level', 1)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.special-schedules.store'), [
            'date' => '2026-12-10',
            'grade_level' => null,
            'name' => 'Ujian Semester',
            'check_in_start' => '06:30',
            'on_time_until' => '07:30',
            'late_tolerance_minutes' => 5,
            'check_out_start' => '10:00',
            'check_out_end' => '11:00',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(SpecialSchedule::query()->whereDate('date', '2026-12-10')->whereNull('grade_level')->exists())->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.holidays.store'), [
            'date' => '2026-12-25',
            'name' => 'Hari Libur Nasional',
            'grade_level' => null,
        ])
        ->assertSessionHasNoErrors();

    expect(Holiday::query()->whereDate('date', '2026-12-25')->whereNull('grade_level')->exists())->toBeTrue();
});

test('kiosk device can be paired once, access kiosk route, and be revoked by admin', function () {
    $admin = createPhase1BAdmin();

    // Unpaired access redirects to pairing page
    $this->get(route('kiosk.index'))->assertRedirect(route('kiosk.pair'));

    $storeResponse = $this->actingAs($admin)
        ->post(route('admin.kiosk-devices.store'), [
            'name' => 'Kiosk Gerbang A',
            'location' => 'Lobi',
        ])
        ->assertRedirect(route('admin.kiosk-devices.index'));

    $pairingCode = $storeResponse->getSession()->get('issued_pairing')['pairing_code'];
    $device = KioskDevice::query()->where('name', 'Kiosk Gerbang A')->firstOrFail();

    $pairResponse = $this->post(route('kiosk.pair.store'), [
        'pairing_code' => $pairingCode,
    ])->assertRedirect(route('kiosk.index'));

    $tokenCookie = collect($pairResponse->headers->getCookies())
        ->first(fn ($c) => $c->getName() === 'kiosk_device_token');

    expect($tokenCookie)->not->toBeNull();

    // Pairing code is one-time use
    $this->post(route('kiosk.pair.store'), [
        'pairing_code' => $pairingCode,
    ])->assertSessionHasErrors('pairing_code');

    // Paired token grants access to /kiosk
    $this->withUnencryptedCookie('kiosk_device_token', $tokenCookie->getValue())
        ->get(route('kiosk.index'))
        ->assertOk();

    // Revoking device blocks access immediately
    $this->actingAs($admin)
        ->post(route('admin.kiosk-devices.revoke', $device))
        ->assertRedirect(route('admin.kiosk-devices.index'));

    $this->withUnencryptedCookie('kiosk_device_token', $tokenCookie->getValue())
        ->get(route('kiosk.index'))
        ->assertRedirect(route('kiosk.pair'));
});

test('admin can sync indonesian public holidays from google ics idempotently and handle api failure', function () {
    $admin = createPhase1BAdmin();

    $icsFirst = implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'BEGIN:VEVENT',
        'DTSTART;VALUE=DATE:20260817',
        'SUMMARY:Hari Kemerdekaan RI',
        'DESCRIPTION:Hari libur nasional',
        'END:VEVENT',
        'BEGIN:VEVENT',
        'DTSTART;VALUE=DATE:20261024',
        'SUMMARY:Diwali',
        'DESCRIPTION:Perayaan\nUntuk menyembunyikan...',
        'END:VEVENT',
        'BEGIN:VEVENT',
        'DTSTART;VALUE=DATE:20250101',
        'SUMMARY:Tahun Baru 2025',
        'DESCRIPTION:Hari libur nasional',
        'END:VEVENT',
        'END:VCALENDAR',
    ]);

    $icsSecond = implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'BEGIN:VEVENT',
        'DTSTART;VALUE=DATE:20260817',
        'SUMMARY:Hari Kemerdekaan Republik Indonesia',
        'DESCRIPTION:Hari libur nasional',
        'END:VEVENT',
        'END:VCALENDAR',
    ]);

    Http::fake([
        'https://calendar.google.com/calendar/ical/*' => Http::sequence()
            ->push($icsFirst, 200)
            ->push($icsSecond, 200)
            ->push('', 503),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.holidays.sync'), ['year' => 2026, 'national_only' => true])
        ->assertRedirect(route('admin.holidays.index'));

    expect(Holiday::query()->whereDate('date', '2026-08-17')->whereNull('grade_level')->count())->toBe(1)
        ->and(Holiday::query()->whereDate('date', '2026-10-24')->exists())->toBeFalse()
        ->and(Holiday::query()->whereDate('date', '2025-01-01')->exists())->toBeFalse();

    // Second sync updates without creating duplicates
    $this->actingAs($admin)
        ->post(route('admin.holidays.sync'), ['year' => 2026, 'national_only' => true])
        ->assertRedirect(route('admin.holidays.index'));

    expect(Holiday::query()->whereDate('date', '2026-08-17')->count())->toBe(1)
        ->and(Holiday::query()->whereDate('date', '2026-08-17')->value('name'))->toBe('Hari Kemerdekaan Republik Indonesia');

    // Serialized Inertia prop preserves Asia/Jakarta date without UTC -1 day shift
    $indexResponse = $this->actingAs($admin)->get(route('admin.holidays.index'))->assertOk();
    $holidaysProp = $indexResponse->viewData('page')['props']['holidays']['data'];
    expect($holidaysProp[0]['start_date'])->toBe('2026-08-17');

    // Failed external feed returns validation error
    $this->actingAs($admin)
        ->post(route('admin.holidays.sync'), ['year' => 2026, 'national_only' => true])
        ->assertSessionHasErrors('sync');
});

test('admin can create semester holiday range idempotently with 60 day limit', function () {
    $admin = createPhase1BAdmin();

    $this->actingAs($admin)
        ->post(route('admin.holidays.range'), [
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-23',
            'name' => 'Libur Semester Ganjil',
            'grade_level' => null,
        ])
        ->assertRedirect(route('admin.holidays.index'));

    expect(Holiday::query()->where('name', 'Libur Semester Ganjil')->count())->toBe(3);

    $indexResponse = $this->actingAs($admin)->get(route('admin.holidays.index'))->assertOk();
    $holidaysProp = $indexResponse->viewData('page')['props']['holidays']['data'];
    expect($holidaysProp)->toHaveCount(1)
        ->and($holidaysProp[0]['start_date'])->toBe('2026-12-21')
        ->and($holidaysProp[0]['end_date'])->toBe('2026-12-23');

    // Rejects ranges exceeding 60 days
    $this->actingAs($admin)
        ->post(route('admin.holidays.range'), [
            'start_date' => '2026-01-01',
            'end_date' => '2026-04-01',
            'name' => 'Terlalu Panjang',
            'grade_level' => null,
        ])
        ->assertSessionHasErrors('end_date');
});
