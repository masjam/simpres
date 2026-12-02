<?php

namespace App\Actions\RfidCard;

use App\Enums\RfidCardStatus;
use App\Models\RfidCard;
use Illuminate\Support\Facades\DB;

class UpdateRfidCardStatusAction
{
    public function execute(RfidCard $rfidCard, RfidCardStatus $status): RfidCard
    {
        return DB::transaction(function () use ($rfidCard, $status): RfidCard {
            $card = RfidCard::query()->whereKey($rfidCard->id)->lockForUpdate()->firstOrFail();

            if ($status === RfidCardStatus::Active && $card->student_id !== null) {
                RfidCard::query()
                    ->where('student_id', $card->student_id)
                    ->where('id', '!=', $card->id)
                    ->where('status', RfidCardStatus::Active->value)
                    ->lockForUpdate()
                    ->update([
                        'status' => RfidCardStatus::Inactive->value,
                        'deactivated_at' => now(),
                    ]);
            }

            $card->update([
                'status' => $status->value,
                'deactivated_at' => $status === RfidCardStatus::Active ? null : now(),
            ]);

            return $card->fresh('student');
        });
    }
}
