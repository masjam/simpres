<?php

namespace App\Actions\Coaching;

use App\Enums\AttendanceStatus;
use App\Enums\CoachingStatus;
use App\Enums\CoachingTriggerType;
use App\Models\Attendance;
use App\Models\Coaching;
use App\Models\CoachingRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SyncCoachingForAttendanceAction
{
    public function execute(Attendance $attendance): void
    {
        DB::transaction(function () use ($attendance): void {
            $qualifies = $attendance->status === AttendanceStatus::Late
                && ! $attendance->late_excused
                && $attendance->counts_toward_attendance;

            if (! $qualifies) {
                Coaching::query()
                    ->where('attendance_id', $attendance->id)
                    ->where('status', '!=', CoachingStatus::Completed->value)
                    ->update(['status' => CoachingStatus::Cancelled->value]);

                return;
            }

            $rules = CoachingRule::query()
                ->where('is_active', true)
                ->whereHas('coachingType', fn ($q) => $q->where('is_active', true))
                ->get();

            $attendanceDate = CarbonImmutable::parse($attendance->date->format('Y-m-d'), 'Asia/Jakarta');
            $qualifyingTypeIds = [];

            foreach ($rules as $rule) {
                if ($rule->trigger_type === CoachingTriggerType::EveryLate) {
                    $qualifyingTypeIds[] = $rule->coaching_type_id;

                    continue;
                }

                if ($rule->trigger_type === CoachingTriggerType::CumulativeLate) {
                    $windowStart = $attendanceDate->subDays(max(0, $rule->period_days - 1))->toDateString();
                    $lateCount = Attendance::query()
                        ->where('student_id', $attendance->student_id)
                        ->where('status', AttendanceStatus::Late->value)
                        ->where('late_excused', false)
                        ->where('counts_toward_attendance', true)
                        ->whereBetween('date', [$windowStart, $attendanceDate->toDateString()])
                        ->count();

                    if ($lateCount >= $rule->threshold_count) {
                        $qualifyingTypeIds[] = $rule->coaching_type_id;
                    }
                }
            }

            $qualifyingTypeIds = array_values(array_unique($qualifyingTypeIds));

            foreach ($qualifyingTypeIds as $typeId) {
                $existing = Coaching::query()
                    ->where('attendance_id', $attendance->id)
                    ->where('coaching_type_id', $typeId)
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    Coaching::query()->create([
                        'student_id' => $attendance->student_id,
                        'attendance_id' => $attendance->id,
                        'coaching_type_id' => $typeId,
                        'scheduled_date' => $attendanceDate->toDateString(),
                        'status' => CoachingStatus::Pending->value,
                    ]);
                } elseif ($existing->status === CoachingStatus::Cancelled) {
                    $existing->update([
                        'status' => CoachingStatus::Pending->value,
                    ]);
                }
            }

            Coaching::query()
                ->where('attendance_id', $attendance->id)
                ->whereNotIn('coaching_type_id', $qualifyingTypeIds === [] ? [0] : $qualifyingTypeIds)
                ->where('status', '!=', CoachingStatus::Completed->value)
                ->update(['status' => CoachingStatus::Cancelled->value]);
        });
    }
}
