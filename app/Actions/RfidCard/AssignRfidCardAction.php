<?php

namespace App\Actions\RfidCard;

use App\Enums\RfidCardStatus;
use App\Models\RfidCard;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignRfidCardAction
{
    /**
     * Assign a 10-digit RFID card to a student, deactivating any previous active card atomically.
     */
    public function execute(Student $student, string $uid, bool $deactivateExisting = true): RfidCard
    {
        return DB::transaction(function () use ($student, $uid, $deactivateExisting): RfidCard {
            $existingCard = RfidCard::query()->where('uid', $uid)->lockForUpdate()->first();

            if (
                $existingCard !== null
                && $existingCard->student_id !== null
                && $existingCard->student_id !== $student->id
                && $existingCard->status === RfidCardStatus::Active
            ) {
                throw ValidationException::withMessages([
                    'uid' => 'Kartu RFID ini sedang aktif digunakan oleh siswa lain.',
                ]);
            }

            if ($deactivateExisting) {
                RfidCard::query()
                    ->where('student_id', $student->id)
                    ->where('status', RfidCardStatus::Active->value)
                    ->lockForUpdate()
                    ->update([
                        'status' => RfidCardStatus::Inactive->value,
                        'deactivated_at' => now(),
                    ]);
            }

            if ($existingCard !== null) {
                $existingCard->update([
                    'student_id' => $student->id,
                    'status' => RfidCardStatus::Active->value,
                    'issued_at' => now(),
                    'deactivated_at' => null,
                ]);

                return $existingCard->fresh('student');
            }

            return RfidCard::query()->create([
                'uid' => $uid,
                'student_id' => $student->id,
                'status' => RfidCardStatus::Active->value,
                'issued_at' => now(),
                'deactivated_at' => null,
            ]);
        });
    }
}
