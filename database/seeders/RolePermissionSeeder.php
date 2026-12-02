<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (UserRole::cases() as $role) {
            Role::query()->firstOrCreate([
                'name' => $role->value,
                'guard_name' => 'web',
            ]);
        }

        $adminEmail = config('app.admin_initial_email');
        $adminPassword = config('app.admin_initial_password');

        if (is_string($adminEmail) && $adminEmail !== '' && is_string($adminPassword) && $adminPassword !== '') {
            $admin = User::query()->firstOrCreate(
                ['email' => $adminEmail],
                [
                    'name' => 'Administrator Sekolah',
                    'password' => $adminPassword,
                    'is_active' => true,
                    'activated_at' => now(),
                ],
            );

            if (! $admin->hasRole(UserRole::Admin->value)) {
                $admin->assignRole(UserRole::Admin->value);
            }
        }
    }
}
