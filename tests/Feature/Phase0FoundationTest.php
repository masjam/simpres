<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role;

test('application timezone is Asia/Jakarta and public registration is disabled', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta');

    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
});

test('role permission seeder creates all seven roles and initial admin from config', function () {
    config([
        'app.admin_initial_email' => 'kepala.admin@sim.test',
        'app.admin_initial_password' => 'RahasiaAdmin#2026',
    ]);

    $this->seed(RolePermissionSeeder::class);

    foreach (UserRole::cases() as $role) {
        expect(Role::query()->where('name', $role->value)->exists())->toBeTrue();
    }

    $admin = User::query()->where('email', 'kepala.admin@sim.test')->first();
    expect($admin)->not->toBeNull()
        ->and($admin->hasRole(UserRole::Admin->value))->toBeTrue();
});

test('admin without 2fa is redirected to security settings while admin with 2fa can access dashboard', function () {
    $this->seed(RolePermissionSeeder::class);

    $adminWithout2fa = User::factory()->create();
    $adminWithout2fa->assignRole(UserRole::Admin->value);

    $this->actingAs($adminWithout2fa)
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));

    $adminWith2fa = User::factory()->withTwoFactor()->create();
    $adminWith2fa->assignRole(UserRole::Admin->value);

    $this->actingAs($adminWith2fa)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'must-revalidate, no-cache, no-store, private');
});

test('user can hold multiple roles and be created without email', function () {
    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->withoutEmail()->create([
        'password' => null,
        'pin_hash' => '123456',
    ]);

    $user->assignRole([UserRole::HomeroomTeacher->value, UserRole::PicketTeacher->value]);

    expect($user->email)->toBeNull()
        ->and($user->hasRole(UserRole::HomeroomTeacher->value))->toBeTrue()
        ->and($user->hasRole(UserRole::PicketTeacher->value))->toBeTrue();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Ibu Siti Aminah',
            'email' => null,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Ibu Siti Aminah');
});

test('login is rate limited after repeated failed attempts', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(429);
});
