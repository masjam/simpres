<?php

namespace App\Actions\Attendance;

use App\Actions\Coaching\SyncCoachingForAttendanceAction;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExcuseLateAction
{
    public function __construct(private SyncCoachingForAttendanceAction $syncCoaching) {}

    public function execute(User $actor, Attendance $attendance, string $reason): Attendance
    {
        return DB::transaction(function () use ($actor, $attendance, $reason): Attendance {
            $locked = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'late_excused' => true,
                'late_excused_by' => $actor->id,
                'late_excused_at' => now(),
                'late_excused_reason' => $reason,
            ]);

            $fresh = $locked->fresh();
            $this->syncCoaching->execute($fresh);

            return $fresh;
        });
    }
}
