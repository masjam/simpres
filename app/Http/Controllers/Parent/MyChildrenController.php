<?php

namespace App\Http\Controllers\Parent;

use App\Actions\Attendance\ResolveScheduleForDateAction;
use App\Actions\ParentAuth\LinkAdditionalChildAction;
use App\Actions\Pickup\RequestPickupAction;
use App\Enums\AttendanceStatus;
use App\Enums\PickupStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ParentAuth\LinkChildRequest;
use App\Models\Attendance;
use App\Models\AttendanceSchedule;
use App\Models\PickupRequest;
use App\Models\SchoolSetting;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyChildrenController extends Controller
{
    public function index(Request $request, ResolveScheduleForDateAction $resolveSchedule): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $dateStr = $now->toDateString();
        $setting = SchoolSetting::current();

        $children = $request->user()
            ->children()
            ->with(['activeEnrollment.classroom:id,name,grade_level'])
            ->orderBy('name')
            ->get(['students.id', 'students.nis', 'students.name', 'students.nickname', 'students.status']);

        $studentIds = $children->pluck('id');

        $attendances = Attendance::query()
            ->whereIn('student_id', $studentIds)
            ->whereDate('date', $dateStr)
            ->get()
            ->keyBy('student_id');

        $latestPickups = PickupRequest::query()
            ->whereIn('student_id', $studentIds)
            ->whereDate('requested_at', $dateStr)
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        $scheduleCache = [];

        $enrichedChildren = $children->map(function (Student $student) use (
            $attendances,
            $latestPickups,
            $resolveSchedule,
            $now,
            $dateStr,
            $setting,
            &$scheduleCache,
        ): array {
            $classroom = $student->activeEnrollment?->classroom;
            $gradeKey = $classroom?->grade_level ?? 'default';

            if (! array_key_exists($gradeKey, $scheduleCache)) {
                $scheduleCache[$gradeKey] = $resolveSchedule->execute($now, $classroom?->grade_level);
            }

            $resolved = $scheduleCache[$gradeKey];
            /** @var Attendance|null $attendance */
            $attendance = $attendances->get($student->id);
            /** @var PickupRequest|null $latestPickup */
            $latestPickup = $latestPickups->get($student->id);

            $eligibility = $this->evaluatePickupEligibility(
                $resolved,
                $attendance,
                $latestPickup,
                $now,
                $dateStr,
                $setting,
            );

            return [
                'id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'nickname' => $student->nickname,
                'status' => $student->status,
                'active_enrollment' => $student->activeEnrollment ? [
                    'classroom' => $classroom ? [
                        'id' => $classroom->id,
                        'name' => $classroom->name,
                        'grade_level' => $classroom->grade_level,
                    ] : null,
                ] : null,
                'today_attendance' => $attendance !== null ? [
                    'status' => $attendance->status->value,
                    'status_label' => $attendance->status->label(),
                    'check_in_at' => $attendance->check_in_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                    'check_out_at' => $attendance->check_out_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                ] : [
                    'status' => null,
                    'status_label' => 'Belum hadir',
                    'check_in_at' => null,
                    'check_out_at' => null,
                ],
                'latest_pickup' => $latestPickup !== null ? [
                    'id' => $latestPickup->id,
                    'status' => $latestPickup->status->value,
                    'status_label' => $latestPickup->status->label(),
                    'requested_at' => $latestPickup->requested_at->setTimezone('Asia/Jakarta')->format('H:i'),
                    'picked_up_at' => $latestPickup->picked_up_at?->setTimezone('Asia/Jakarta')->format('H:i'),
                ] : null,
                'pickup_eligibility' => $eligibility,
            ];
        })->values();

        return Inertia::render('Parent/Children/Index', [
            'children' => $enrichedChildren,
        ]);
    }

    /**
     * @param  array{is_holiday: bool, counts_toward_attendance: bool, schedule: AttendanceSchedule|null}  $resolved
     * @return array{can_request: bool, reason: ?string, opens_at: ?string, cooldown_until: ?string}
     */
    private function evaluatePickupEligibility(
        array $resolved,
        ?Attendance $attendance,
        ?PickupRequest $latestPickup,
        CarbonImmutable $now,
        string $dateStr,
        SchoolSetting $setting,
    ): array {
        $opensAt = null;
        $cooldownUntil = null;

        if ($resolved['is_holiday'] || $resolved['schedule'] === null || ! $resolved['counts_toward_attendance']) {
            return [
                'can_request' => false,
                'reason' => 'Penjemputan tidak aktif pada hari libur atau di luar jadwal sekolah.',
                'opens_at' => null,
                'cooldown_until' => null,
            ];
        }

        $checkOutStart = CarbonImmutable::parse(
            $dateStr.' '.$resolved['schedule']->check_out_start,
            'Asia/Jakarta',
        );
        $openAt = $checkOutStart->subMinutes($setting->pickup_open_minutes_before_dismissal);
        $opensAt = $openAt->format('H:i');

        if ($now->lessThan($openAt)) {
            return [
                'can_request' => false,
                'reason' => "Tombol penjemputan baru dibuka {$setting->pickup_open_minutes_before_dismissal} menit sebelum jam pulang ({$opensAt}).",
                'opens_at' => $opensAt,
                'cooldown_until' => null,
            ];
        }

        if ($attendance !== null && in_array($attendance->status, [
            AttendanceStatus::Sick,
            AttendanceStatus::Excused,
            AttendanceStatus::Absent,
        ], true)) {
            return [
                'can_request' => false,
                'reason' => "Ananda tercatat {$attendance->status->label()} hari ini sehingga panggilan penjemputan tidak dapat dibuat.",
                'opens_at' => $opensAt,
                'cooldown_until' => null,
            ];
        }

        if ($latestPickup !== null && in_array($latestPickup->status, [PickupStatus::Waiting, PickupStatus::Called], true)) {
            return [
                'can_request' => false,
                'reason' => 'Permintaan penjemputan untuk ananda masih aktif diproses.',
                'opens_at' => $opensAt,
                'cooldown_until' => null,
            ];
        }

        if ($latestPickup !== null) {
            $cooldownEnd = $latestPickup->requested_at->toImmutable()->setTimezone('Asia/Jakarta')
                ->addMinutes($setting->pickup_cooldown_minutes);
            $cooldownUntil = $cooldownEnd->format('H:i');

            if ($now->lessThan($cooldownEnd)) {
                $remaining = max(1, (int) ceil($now->diffInSeconds($cooldownEnd) / 60));

                return [
                    'can_request' => false,
                    'reason' => "Mohon tunggu {$remaining} menit lagi sebelum mengirim panggilan penjemputan berikutnya.",
                    'opens_at' => $opensAt,
                    'cooldown_until' => $cooldownUntil,
                ];
            }
        }

        return [
            'can_request' => true,
            'reason' => null,
            'opens_at' => $opensAt,
            'cooldown_until' => $cooldownUntil,
        ];
    }

    public function showLink(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        return Inertia::render('Parent/Children/Link');
    }

    public function link(LinkChildRequest $request, LinkAdditionalChildAction $action): RedirectResponse
    {
        $student = $action->execute(
            $request->user(),
            $request->string('nis')->value(),
            $request->string('birth_date')->value(),
            $request->string('activation_code')->value(),
        );

        return to_route('parent.children.index')
            ->with('status', "{$student->name} berhasil ditautkan ke akun keluarga Anda.");
    }

    public function requestPickup(Request $request, Student $student, RequestPickupAction $action): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(UserRole::Parent->value), 403);

        $action->execute($request->user(), $student);

        return back()->with('status', "Panggilan penjemputan untuk {$student->name} telah dikirim.");
    }
}
