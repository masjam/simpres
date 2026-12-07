<?php

namespace App\Actions\Kiosk;

use App\Actions\Attendance\RecalculateAttendanceFromTapLogsAction;
use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Enums\AttendanceStatus;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use App\Enums\TapResult;
use App\Models\Attendance;
use App\Models\KioskDevice;
use App\Models\RfidCard;
use App\Models\TapLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RecordKioskTapAction
{
    public function __construct(
        private ResolveScheduleForDateAction $resolveSchedule,
        private RecalculateAttendanceFromTapLogsAction $recalculate,
    ) {}

    /**
     * Record a kiosk RFID tap idempotently by UUID and recalculate attendance.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function execute(KioskDevice $device, array $data, ?CarbonImmutable $receivedAt = null): array
    {
        $receivedAt ??= CarbonImmutable::now('Asia/Jakarta');
        $uuid = (string) $data['uuid'];
        $uid = trim((string) $data['uid']);
        $tappedAt = CarbonImmutable::parse((string) $data['tapped_at'])->setTimezone('Asia/Jakarta');

        if (($replay = $this->replayExistingTap($uuid)) !== null) {
            return $replay;
        }

        try {
            return $this->recordNewTap($device, $data, $uuid, $uid, $tappedAt, $receivedAt);
        } catch (UniqueConstraintViolationException $e) {
            return $this->replayExistingTap($uuid) ?? throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function replayExistingTap(string $uuid): ?array
    {
        $existingLog = TapLog::query()
            ->with(['student.activeEnrollment.classroom:id,name,grade_level'])
            ->where('uuid', $uuid)
            ->first();

        if ($existingLog === null) {
            return null;
        }

        $attendance = $existingLog->student_id !== null
            ? Attendance::query()
                ->where('student_id', $existingLog->student_id)
                ->whereDate('date', $existingLog->tapped_at->setTimezone('Asia/Jakarta')->toDateString())
                ->first()
            : null;

        return $this->formatResponse($existingLog, $attendance, true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function recordNewTap(
        KioskDevice $device,
        array $data,
        string $uuid,
        string $uid,
        CarbonImmutable $tappedAt,
        CarbonImmutable $receivedAt,
    ): array {

        $clockOffsetSeconds = $this->resolveClockOffsetSeconds($data, $receivedAt);
        $isSuspiciousTime = $this->isSuspiciousTime($tappedAt, $receivedAt, $clockOffsetSeconds);

        $card = RfidCard::query()
            ->with(['student.activeEnrollment.classroom:id,name,grade_level'])
            ->where('uid', $uid)
            ->first();

        if ($card === null || $card->student === null) {
            $log = TapLog::query()->create([
                'uuid' => $uuid,
                'student_id' => null,
                'uid' => $uid,
                'tapped_at' => $tappedAt,
                'received_at' => $receivedAt,
                'clock_offset_seconds' => $clockOffsetSeconds,
                'is_suspicious_time' => $isSuspiciousTime,
                'kiosk_device_id' => $device->id,
                'result' => TapResult::UnknownCard->value,
            ]);

            return $this->formatResponse($log, null, false);
        }

        $student = $card->student;

        if ($card->status !== RfidCardStatus::Active || $student->status !== StudentStatus::Active) {
            $log = TapLog::query()->create([
                'uuid' => $uuid,
                'student_id' => $student->id,
                'uid' => $uid,
                'tapped_at' => $tappedAt,
                'received_at' => $receivedAt,
                'clock_offset_seconds' => $clockOffsetSeconds,
                'is_suspicious_time' => $isSuspiciousTime,
                'kiosk_device_id' => $device->id,
                'result' => TapResult::InactiveCard->value,
            ]);

            return $this->formatResponse($log, null, false);
        }

        $dateStr = $tappedAt->toDateString();

        return DB::transaction(function () use (
            $uuid,
            $uid,
            $student,
            $tappedAt,
            $receivedAt,
            $clockOffsetSeconds,
            $isSuspiciousTime,
            $device,
            $dateStr
        ): array {
            $existingAttendance = Attendance::query()
                ->where('student_id', $student->id)
                ->whereDate('date', $dateStr)
                ->lockForUpdate()
                ->first();

            if ($existingAttendance !== null && in_array($existingAttendance->status, [AttendanceStatus::Sick, AttendanceStatus::Excused], true)) {
                $log = TapLog::query()->create([
                    'uuid' => $uuid,
                    'student_id' => $student->id,
                    'uid' => $uid,
                    'tapped_at' => $tappedAt,
                    'received_at' => $receivedAt,
                    'clock_offset_seconds' => $clockOffsetSeconds,
                    'is_suspicious_time' => $isSuspiciousTime,
                    'kiosk_device_id' => $device->id,
                    'result' => TapResult::ConflictExcused->value,
                ]);

                return $this->formatResponse($log->load('student.activeEnrollment.classroom:id,name,grade_level'), $existingAttendance, false);
            }

            $gradeLevel = $student->activeEnrollment?->classroom?->grade_level;
            $resolved = $this->resolveSchedule->execute($tappedAt, $gradeLevel);
            $result = $this->determineTapResult($student->id, $tappedAt, $resolved);

            $log = TapLog::query()->create([
                'uuid' => $uuid,
                'student_id' => $student->id,
                'uid' => $uid,
                'tapped_at' => $tappedAt,
                'received_at' => $receivedAt,
                'clock_offset_seconds' => $clockOffsetSeconds,
                'is_suspicious_time' => $isSuspiciousTime,
                'kiosk_device_id' => $device->id,
                'result' => $result->value,
            ]);

            $attendance = $this->recalculate->execute($student, $tappedAt);

            return $this->formatResponse($log->load('student.activeEnrollment.classroom:id,name,grade_level'), $attendance, false);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveClockOffsetSeconds(array $data, CarbonImmutable $receivedAt): ?int
    {
        if (isset($data['clock_offset_seconds']) && is_numeric($data['clock_offset_seconds'])) {
            return (int) $data['clock_offset_seconds'];
        }

        if (! empty($data['device_time'])) {
            $deviceTime = CarbonImmutable::parse((string) $data['device_time'])->setTimezone('Asia/Jakarta');

            return (int) $receivedAt->diffInSeconds($deviceTime, false);
        }

        return null;
    }

    private function isSuspiciousTime(CarbonImmutable $tappedAt, CarbonImmutable $receivedAt, ?int $clockOffsetSeconds): bool
    {
        $maxFutureSeconds = (int) config('kiosk.suspicious_future_seconds', 60);
        if ($tappedAt->greaterThan($receivedAt->addSeconds($maxFutureSeconds))) {
            return true;
        }

        $maxOffsetSeconds = (int) config('kiosk.suspicious_clock_offset_seconds', 120);
        if ($clockOffsetSeconds !== null && abs($clockOffsetSeconds) > $maxOffsetSeconds) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{is_holiday: bool, counts_toward_attendance: bool, schedule: mixed}  $resolved
     */
    private function determineTapResult(int $studentId, CarbonImmutable $tappedAt, array $resolved): TapResult
    {
        $existingTaps = TapLog::query()
            ->where('student_id', $studentId)
            ->whereBetween('tapped_at', [$tappedAt->startOfDay(), $tappedAt->endOfDay()])
            ->whereIn('result', [
                TapResult::AcceptedIn->value,
                TapResult::AcceptedOut->value,
                TapResult::HolidayActivity->value,
            ])
            ->orderBy('tapped_at')
            ->orderBy('id')
            ->get();

        $doubleTapSeconds = (int) config('kiosk.double_tap_minutes', 30) * 60;

        if ($existingTaps->isNotEmpty()) {
            $firstTap = $existingTaps->first();
            $secondsDiff = abs($tappedAt->getTimestamp() - $firstTap->tapped_at->getTimestamp());

            if ($secondsDiff < $doubleTapSeconds) {
                return TapResult::IgnoredDoubleTap;
            }

            if ($resolved['schedule'] === null) {
                return TapResult::HolidayActivity;
            }

            if ($tappedAt->lessThan($firstTap->tapped_at)) {
                $checkOutStart = CarbonImmutable::parse(
                    $tappedAt->toDateString().' '.$resolved['schedule']->check_out_start,
                    'Asia/Jakarta',
                );

                return ($resolved['counts_toward_attendance'] && $tappedAt->greaterThanOrEqualTo($checkOutStart))
                    ? TapResult::AcceptedOut
                    : TapResult::AcceptedIn;
            }

            return TapResult::AcceptedOut;
        }

        if ($resolved['schedule'] === null) {
            return TapResult::HolidayActivity;
        }

        $checkOutStart = CarbonImmutable::parse(
            $tappedAt->toDateString().' '.$resolved['schedule']->check_out_start,
            'Asia/Jakarta',
        );

        if ($resolved['counts_toward_attendance'] && $tappedAt->greaterThanOrEqualTo($checkOutStart)) {
            return TapResult::AcceptedOut;
        }

        return TapResult::AcceptedIn;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatResponse(TapLog $log, ?Attendance $attendance, bool $duplicate): array
    {
        $student = $log->student;
        $result = $log->result;

        $message = match ($result) {
            TapResult::UnknownCard => 'Kartu RFID tidak dikenal. Hubungi petugas piket.',
            TapResult::InactiveCard => 'Kartu RFID atau status siswa tidak aktif. Hubungi petugas piket.',
            TapResult::ConflictExcused => "Siswa tercatat {$attendance?->status?->label()}. Hubungi wali kelas atau guru piket.",
            TapResult::IgnoredDoubleTap => 'Tap ganda dalam 30 menit diabaikan.',
            TapResult::HolidayActivity => 'Presensi kegiatan hari libur tercatat.',
            TapResult::AcceptedOut => $attendance?->not_checked_in
                ? 'Tap pulang tercatat (belum tap masuk, menunggu konfirmasi).'
                : ($attendance?->early_leave ? 'Tap pulang cepat tercatat (menunggu konfirmasi).' : 'Selamat jalan! Presensi pulang tercatat.'),
            TapResult::AcceptedIn => $attendance?->status === AttendanceStatus::Late
                ? "Selamat datang! Tercatat terlambat {$attendance->late_minutes} menit."
                : 'Selamat datang! Presensi masuk tercatat.',
        };

        return [
            'uuid' => $log->uuid,
            'duplicate' => $duplicate,
            'result' => $result->value,
            'result_label' => $result->label(),
            'message' => $message,
            'warning' => in_array($result, [TapResult::ConflictExcused, TapResult::IgnoredDoubleTap], true)
                || ($attendance?->early_leave ?? false)
                || ($attendance?->not_checked_in ?? false),
            'is_suspicious_time' => $log->is_suspicious_time,
            'tapped_at' => $log->tapped_at->setTimezone('Asia/Jakarta')->toIso8601String(),
            'student' => $student !== null ? [
                'id' => $student->id,
                'name' => $student->name,
                'nickname' => $student->nickname ?? $student->name,
                'classroom_name' => $student->activeEnrollment?->classroom?->name,
            ] : null,
            'attendance' => $attendance !== null ? [
                'status' => $attendance->status->value,
                'status_label' => $attendance->status->label(),
                'check_in_at' => $attendance->check_in_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
                'check_out_at' => $attendance->check_out_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
                'late_minutes' => $attendance->late_minutes,
                'early_leave' => $attendance->early_leave,
                'not_checked_in' => $attendance->not_checked_in,
                'counts_toward_attendance' => $attendance->counts_toward_attendance,
            ] : null,
        ];
    }
}
