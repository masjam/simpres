<?php

namespace App\Actions\Attendance;

use App\Enums\ConfirmationStatus;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConfirmEarlyLeaveAction
{
    public function execute(
        User $actor,
        Attendance $attendance,
        ConfirmationStatus $decision,
        ?string $note = null,
    ): Attendance {
        return DB::transaction(function () use ($actor, $attendance, $decision, $note): Attendance {
            $locked = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();

            $payload = [
                'early_leave_status' => $decision->value,
                'early_leave_confirmed_by' => $actor->id,
                'early_leave_confirmed_at' => now(),
                'early_leave_note' => $note,
            ];

            if ($decision === ConfirmationStatus::Rejected) {
                $payload['check_out_at'] = null;
                $payload['check_out_photo_path'] = null;
                $payload['not_checked_out'] = true;
                $payload['is_check_out_locked'] = true;
            }

            $locked->update($payload);

            return $locked->fresh();
        });
    }
}
