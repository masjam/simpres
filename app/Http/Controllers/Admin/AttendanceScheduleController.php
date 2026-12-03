<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttendanceScheduleRequest;
use App\Models\AttendanceSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AttendanceSchedule::class);

        $query = AttendanceSchedule::query()
            ->orderBy('day_of_week')
            ->orderBy('grade_level');

        return Inertia::render('Admin/Schedules/Index', [
            'schedules' => $this->paginateWithPerPage($query, $request, 15),
        ]);
    }

    public function store(AttendanceScheduleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        AttendanceSchedule::query()->updateOrCreate(
            [
                'day_of_week' => $validated['day_of_week'],
                'grade_level' => $validated['grade_level'],
            ],
            $validated,
        );

        return to_route('admin.schedules.index')
            ->with('status', 'Jadwal presensi berhasil disimpan.');
    }

    public function destroy(AttendanceSchedule $schedule): RedirectResponse
    {
        $this->authorize('delete', $schedule);

        $schedule->delete();

        return to_route('admin.schedules.index')
            ->with('status', 'Jadwal presensi berhasil dihapus.');
    }
}
