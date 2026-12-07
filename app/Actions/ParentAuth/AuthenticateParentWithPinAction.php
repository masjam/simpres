<?php

namespace App\Actions\ParentAuth;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateParentWithPinAction
{
    public const MAX_FAILED_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    public function execute(string $nis, string $pin): User
    {
        $student = Student::query()->where('nis', trim($nis))->first();

        /** @var User|null $parent */
        $parent = $student?->parents()
            ->where('is_active', true)
            ->first();

        if ($parent === null || ! $parent->hasRole(UserRole::Parent->value)) {
            throw ValidationException::withMessages([
                'nis' => 'NIS atau PIN tidak sesuai.',
            ]);
        }

        if ($parent->pin_locked_until !== null && $parent->pin_locked_until->isFuture()) {
            $minutes = max(1, (int) ceil(now()->diffInSeconds($parent->pin_locked_until) / 60));

            throw ValidationException::withMessages([
                'nis' => "Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi dalam {$minutes} menit.",
            ]);
        }

        if ($parent->pin_hash === null || ! Hash::check($pin, $parent->pin_hash)) {
            $baseAttempts = ($parent->pin_locked_until !== null && $parent->pin_locked_until->isPast())
                ? 0
                : $parent->pin_failed_attempts;
            $attempts = $baseAttempts + 1;
            $lockedUntil = $attempts >= self::MAX_FAILED_ATTEMPTS
                ? now()->addMinutes(self::LOCKOUT_MINUTES)
                : null;

            $parent->update([
                'pin_failed_attempts' => $attempts,
                'pin_locked_until' => $lockedUntil,
            ]);

            if ($lockedUntil !== null) {
                throw ValidationException::withMessages([
                    'nis' => 'Akun terkunci selama 15 menit karena 5 kali salah memasukkan PIN.',
                ]);
            }

            throw ValidationException::withMessages([
                'nis' => 'NIS atau PIN tidak sesuai.',
            ]);
        }

        $parent->update([
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        return $parent;
    }
}
