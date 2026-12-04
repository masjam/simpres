<?php

namespace App\Actions\Pickup;

use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Enums\AttendanceStatus;
use App\Enums\PickupStatus;
use App\Events\PickupCalled;
use App\Models\Attendance;
use App\Models\PickupRequest;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestPickupAction
{
    public function __construct(private ResolveScheduleForDateAction $resolveSchedule) {}

    public function execute(User $parent, Student $student, ?CarbonImmutable $now = null): PickupRequest
    {
        $now = ($now ?? CarbonImmutable::now('Asia/Jakarta'))->setTimezone('Asia/Jakarta');

        abort_unless(
            $parent->children()->where('students.id', $student->id)->exists(),
            403,
            'Anda tidak memiliki akses penjemputan untuk siswa ini.',
        );

        return DB::transaction(function () use ($parent, $student, $now): PickupRequest {
            $lockedStudent = Student::query()
                ->with('activeEnrollment.classroom:id,name,grade_level')
                ->whereKey($student->id)
                ->lockForUpdate()
                ->firstOrFail();

            $classroom = $lockedStudent->activeEnrollment?->classroom;
            $resolved = $this->resolveSchedule->execute($now, $classroom?->grade_level);

            if ($resolved['is_holiday'] || $resolved['schedule'] === null || ! $resolved['counts_toward_attendance']) {
                throw ValidationException::withMessages([
                    'pickup' => 'Penjemputan tidak aktif pada hari libur atau di luar jadwal sekolah.',
                ]);
            }

            $setting = SchoolSetting::current();
            $dateStr = $now->toDateString();

            $checkOutStart = CarbonImmutable::parse(
                $dateStr.' '.$resolved['schedule']->check_out_start,
                'Asia/Jakarta',
            );
            $openAt = $checkOutStart->subMinutes($setting->pickup_open_minutes_before_dismissal);

            if ($now->lessThan($openAt)) {
                throw ValidationException::withMessages([
                    'pickup' => "Tombol penjemputan baru dibuka {$setting->pickup_open_minutes_before_dismissal} menit sebelum jam pulang ({$openAt->format('H:i')}).",
                ]);
            }

            $attendance = Attendance::query()
                ->where('student_id', $lockedStudent->id)
                ->whereDate('date', $dateStr)
                ->first();

            if ($attendance !== null && in_array($attendance->status, [
                AttendanceStatus::Sick,
                AttendanceStatus::Excused,
                AttendanceStatus::Absent,
            ], true)) {
                throw ValidationException::withMessages([
                    'pickup' => "Ananda tercatat {$attendance->status->label()} hari ini sehingga panggilan penjemputan tidak dapat dibuat.",
                ]);
            }

            $latestRequest = PickupRequest::query()
                ->where('student_id', $lockedStudent->id)
                ->whereDate('requested_at', $dateStr)
                ->lockForUpdate()
                ->orderByDesc('requested_at')
                ->orderByDesc('id')
                ->first();

            if ($latestRequest !== null) {
                if (in_array($latestRequest->status, [PickupStatus::Waiting, PickupStatus::Called], true)) {
                    throw ValidationException::withMessages([
                        'pickup' => 'Permintaan penjemputan untuk ananda masih aktif diproses.',
                    ]);
                }

                $cooldownEnd = $latestRequest->requested_at->toImmutable()->setTimezone('Asia/Jakarta')
                    ->addMinutes($setting->pickup_cooldown_minutes);

                if ($now->lessThan($cooldownEnd)) {
                    $remaining = max(1, (int) ceil($now->diffInSeconds($cooldownEnd) / 60));

                    throw ValidationException::withMessages([
                        'pickup' => "Mohon tunggu {$remaining} menit lagi sebelum mengirim panggilan penjemputan berikutnya.",
                    ]);
                }
            }

            $pickup = PickupRequest::query()->create([
                'student_id' => $lockedStudent->id,
                'parent_id' => $parent->id,
                'status' => PickupStatus::Called->value,
                'requested_at' => $now,
                'called_at' => $now,
            ]);

            DB::afterCommit(fn () => PickupCalled::dispatch($pickup));

            return $pickup;
        });
    }
}
