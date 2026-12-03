<?php

namespace App\Actions\Attendance;

use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConfirmNotCheckedInAction
{
    public function __construct(private SyncCoachingForAttendanceAction $syncCoaching) {}

    public function execute(
        User $actor,
        Attendance $attendance,
        ConfirmationStatus $decision,
        ?AttendanceStatus $finalStatus = null,
        ?string $note = null,
    ): Attendance {
        return DB::transaction(function () use ($actor, $attendance, $decision, $finalStatus, $note): Attendance {
            $locked = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();

            $payload = [
                'not_checked_in_status' => $decision->value,
                'not_checked_in_confirmed_by' => $actor->id,
                'not_checked_in_confirmed_at' => now(),
            ];

            if ($decision === ConfirmationStatus::Rejected) {
                $payload['check_out_at'] = null;
                $payload['check_out_photo_path'] = null;
                $payload['is_check_out_locked'] = true;
                $payload['is_status_locked'] = true;
                $payload['status'] = ($finalStatus ?? AttendanceStatus::Absent)->value;
                $payload['notes'] = $note;
                $payload['recorded_by'] = $actor->id;
            }

            $locked->update($payload);
            $fresh = $locked->fresh();

            $this->syncCoaching->execute($fresh);

            return $fresh;
        });
    }
}
