<?php

namespace App\Actions\Attendance;

use App\Enums\LateReasonType;
use App\Models\Attendance;
use App\Models\User;

class RecordLateReasonAction
{
    public function execute(
        User $actor,
        Attendance $attendance,
        LateReasonType $reasonType,
        ?string $note = null,
    ): Attendance {
        $attendance->update([
            'late_reason_type' => $reasonType->value,
            'late_reason_note' => $note,
            'recorded_by' => $actor->id,
        ]);

        return $attendance->fresh();
    }
}
