<?php

namespace App\Actions\ParentAuth;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LinkAdditionalChildAction
{
    private const GENERIC_ERROR = 'Data anak tidak cocok atau kode sudah tidak berlaku.';

    public function execute(
        User $parent,
        string $nis,
        string $birthDate,
        string $activationCode,
    ): Student {
        return DB::transaction(function () use ($parent, $nis, $birthDate, $activationCode): Student {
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

            $parent->children()->attach($student->id, [
                'relationship' => 'Orang Tua',
            ]);

            $student->update([
                'activation_code_hash' => null,
                'activation_code_expires_at' => null,
            ]);

            return $student;
        });
    }
}
