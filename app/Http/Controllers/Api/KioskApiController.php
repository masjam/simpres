<?php

namespace App\Http\Controllers\Api;

use App\Actions\Kiosk\RecordKioskTapAction;
use App\Enums\PickupStatus;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kiosk\KioskPhotoUploadRequest;
use App\Http\Requests\Kiosk\KioskSyncOfflineRequest;
use App\Http\Requests\Kiosk\KioskTapRequest;
use App\Http\Requests\Kiosk\KioskVerifyPinRequest;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\Holiday;
use App\Models\KioskDevice;
use App\Models\PickupRequest;
use App\Models\RfidCard;
use App\Models\SpecialSchedule;
use App\Models\TapLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class KioskApiController extends Controller
{
    public function bootstrap(Request $request): JsonResponse
    {
        /** @var KioskDevice $device */
        $device = $request->attributes->get('kiosk_device');

        $now = CarbonImmutable::now('Asia/Jakarta');
        $endDate = $now->addDays((int) config('kiosk.bootstrap_days', 14))->toDateString();
        $startDate = $now->toDateString();

        $students = RfidCard::query()
            ->where('status', RfidCardStatus::Active->value)
            ->whereHas('student', fn ($q) => $q->where('status', StudentStatus::Active->value))
            ->with([
                'student:id,name,nickname',
                'student.activeEnrollment.classroom:id,name,grade_level',
            ])
            ->get()
            ->map(fn (RfidCard $card): array => [
                'student_id' => $card->student_id,
                'uid' => $card->uid,
                'name' => $card->student?->name,
                'nickname' => $card->student?->nickname ?? $card->student?->name,
                'classroom_name' => $card->student?->activeEnrollment?->classroom?->name,
                'grade_level' => $card->student?->activeEnrollment?->classroom?->grade_level,
            ])
            ->values();

        $schedules = AttendanceSchedule::query()
            ->where('is_active', true)
            ->orderBy('day_of_week')
            ->orderBy('grade_level')
            ->get([
                'id',
                'day_of_week',
                'grade_level',
                'check_in_start',
                'on_time_until',
                'late_tolerance_minutes',
                'check_out_start',
                'check_out_end',
            ]);

        $specialSchedules = SpecialSchedule::query()
            ->where('is_active', true)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get([
                'id',
                'date',
                'grade_level',
                'name',
                'check_in_start',
                'on_time_until',
                'late_tolerance_minutes',
                'check_out_start',
                'check_out_end',
            ]);

        $holidays = Holiday::query()
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get(['id', 'date', 'name', 'grade_level']);

        return response()->json([
            'server_time' => $now->toIso8601String(),
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'location' => $device->location,
            ],
            'students' => $students,
            'schedules' => $schedules,
            'special_schedules' => $specialSchedules,
            'holidays' => $holidays,
        ]);
    }

    public function tap(KioskTapRequest $request, RecordKioskTapAction $action): JsonResponse
    {
        /** @var KioskDevice $device */
        $device = $request->attributes->get('kiosk_device');

        $result = $action->execute($device, $request->validated());

        return response()->json($result);
    }

    public function syncOffline(KioskSyncOfflineRequest $request, RecordKioskTapAction $action): JsonResponse
    {
        /** @var KioskDevice $device */
        $device = $request->attributes->get('kiosk_device');

        $taps = collect($request->validated('taps'))
            ->sortBy('tapped_at')
            ->values();

        $results = [];

        foreach ($taps as $tapData) {
            $results[] = $action->execute($device, $tapData);
        }

        return response()->json([
            'synced' => count($results),
            'results' => $results,
        ]);
    }

    public function uploadPhoto(
        KioskPhotoUploadRequest $request,
        TapLog $tapLog,
    ): JsonResponse {
        /** @var KioskDevice $device */
        $device = $request->attributes->get('kiosk_device');

        abort_unless($tapLog->kiosk_device_id === $device->id, 403, 'Foto hanya dapat diunggah oleh perangkat kiosk yang sama.');

        $dateFolder = $tapLog->tapped_at->setTimezone('Asia/Jakarta')->toDateString();
        $extension = $request->file('photo')->extension() ?: 'jpg';
        $path = $request->file('photo')->storeAs(
            "tap-photos/{$dateFolder}",
            "{$tapLog->uuid}.{$extension}",
            'local',
        );

        $tapLog->update(['photo_path' => $path]);

        if ($tapLog->student_id !== null) {
            $attendance = Attendance::query()
                ->where('student_id', $tapLog->student_id)
                ->whereDate('date', $dateFolder)
                ->first();

            if ($attendance !== null) {
                $updates = [];
                if ($attendance->check_in_at !== null && $attendance->check_in_at->equalTo($tapLog->tapped_at)) {
                    $updates['check_in_photo_path'] = $path;
                }
                if ($attendance->check_out_at !== null && $attendance->check_out_at->equalTo($tapLog->tapped_at)) {
                    $updates['check_out_photo_path'] = $path;
                }
                if ($updates !== []) {
                    $attendance->update($updates);
                }
            }
        }

        return response()->json([
            'uuid' => $tapLog->uuid,
            'photo_uploaded' => true,
        ]);
    }

    public function verifyPin(KioskVerifyPinRequest $request): JsonResponse
    {
        $pin = (string) $request->string('pin');
        $configuredPin = (string) config('kiosk.officer_pin', '');

        if ($configuredPin !== '' && hash_equals($configuredPin, $pin)) {
            return response()->json(['valid' => true]);
        }

        $matchedStaff = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                UserRole::Admin->value,
                UserRole::Teacher->value,
                UserRole::PicketTeacher->value,
            ]))
            ->where('is_active', true)
            ->whereNotNull('pin_hash')
            ->get(['id', 'pin_hash'])
            ->contains(fn (User $user): bool => Hash::check($pin, (string) $user->pin_hash));

        if (! $matchedStaff) {
            return response()->json([
                'valid' => false,
                'message' => 'PIN petugas tidak valid.',
            ], 422);
        }

        return response()->json(['valid' => true]);
    }

    public function pickups(): JsonResponse
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $pickups = PickupRequest::query()
            ->with([
                'student:id,name,nickname,pronunciation_name',
                'student.activeEnrollment.classroom:id,name',
            ])
            ->whereDate('requested_at', $today)
            ->whereIn('status', [PickupStatus::Waiting->value, PickupStatus::Called->value])
            ->orderBy('requested_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PickupRequest $p): array => [
                'id' => $p->id,
                'nickname' => $p->student?->pronunciation_name
                    ?: ($p->student?->nickname ?: ($p->student?->name ?? '')),
                'classroom_name' => $p->student?->activeEnrollment?->classroom?->name,
                'status' => $p->status->value,
            ])
            ->values();

        return response()->json([
            'pickups' => $pickups,
        ]);
    }
}
