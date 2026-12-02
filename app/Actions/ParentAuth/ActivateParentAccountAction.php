<?php

namespace App\Actions\ParentAuth;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ActivateParentAccountAction
{
    private const GENERIC_ERROR = 'Data aktivasi tidak cocok atau kode sudah tidak berlaku.';

    public function execute(
        string $nis,
        string $birthDate,
        string $activationCode,
        string $parentName,
        ?string $phone,
        string $pin,
    ): User {
        return DB::transaction(function () use ($nis, $birthDate, $activationCode, $parentName, $phone, $pin): User {
            $student = Student::query()
                ->where('nis', trim($nis))
                ->lockForUpdate()
                ->first();

            if (
                $student === null
                || $student->birth_date->format('Y-m-d') !== $birthDate
                || $student->activation_code_hash === null
                || $student->activation_code_expires_at === null
                || $student->activation_code_expires_at->isPast()
                || ! Hash::check(strtoupper(trim($activationCode)), $student->activation_code_hash)
                || DB::table('parent_student')->where('student_id', $student->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'activation' => self::GENERIC_ERROR,
                ]);
            }

            $user = User::query()->create([
                'name' => trim($parentName),
                'email' => null,
                'phone' => $phone ? trim($phone) : null,
                'password' => null,
                'pin_hash' => $pin,
                'pin_failed_attempts' => 0,
                'pin_locked_until' => null,
                'activated_at' => now(),
                'is_active' => true,
            ]);

            $user->assignRole(UserRole::Parent->value);

            $user->children()->attach($student->id, [
                'relationship' => 'Orang Tua',
            ]);

            $student->update([
                'activation_code_hash' => null,
                'activation_code_expires_at' => null,
            ]);

            return $user;
        });
    }
}
