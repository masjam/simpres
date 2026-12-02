<?php

namespace App\Actions\ParentAuth;

use App\Enums\StudentStatus;
use App\Models\Classroom;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class IssueStudentActivationCodeAction
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Issue a single-use activation code for a student (returned in plain text once).
     *
     * @return array{code: string, expires_at: string}
     */
    public function execute(Student $student, int $validDays = 14): array
    {
        $code = $this->generateCode();
        $expiresAt = now()->addDays($validDays);

        $student->update([
            'activation_code_hash' => Hash::make($code),
            'activation_code_expires_at' => $expiresAt,
        ]);

        return [
            'code' => $code,
            'expires_at' => $expiresAt->format('Y-m-d H:i'),
        ];
    }

    /**
     * Issue fresh single-use activation codes for all unlinked active students in a classroom.
     *
     * @return array<int, array{nis: string, name: string, birth_date: string, classroom: string, code: string, expires_at: string}>
     */
    public function issueForClassroom(Classroom $classroom, int $validDays = 14): array
    {
        return DB::transaction(function () use ($classroom, $validDays): array {
            $students = Student::query()
                ->where('status', StudentStatus::Active->value)
                ->whereHas('activeEnrollment', fn ($q) => $q->where('classroom_id', $classroom->id))
                ->whereDoesntHave('parents')
                ->orderBy('name')
                ->get();

            $expiresAt = now()->addDays($validDays);
            $issued = [];

            foreach ($students as $student) {
                $code = $this->generateCode();

                $student->update([
                    'activation_code_hash' => Hash::make($code),
                    'activation_code_expires_at' => $expiresAt,
                ]);

                $issued[] = [
                    'nis' => $student->nis,
                    'name' => $student->name,
                    'birth_date' => $student->birth_date->format('Y-m-d'),
                    'classroom' => $classroom->name,
                    'code' => $code,
                    'expires_at' => $expiresAt->format('Y-m-d H:i'),
                ];
            }

            return $issued;
        });
    }

    private function generateCode(int $length = 8): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
