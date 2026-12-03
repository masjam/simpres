<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SpecialScheduleRequest;
use App\Models\SpecialSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SpecialScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SpecialSchedule::class);

        $query = SpecialSchedule::query()
            ->orderByDesc('date')
            ->orderBy('grade_level');

        return Inertia::render('Admin/SpecialSchedules/Index', [
            'specialSchedules' => $this->paginateWithPerPage($query, $request, 15),
        ]);
    }

    public function store(SpecialScheduleRequest $request): RedirectResponse
    {
        SpecialSchedule::query()->create($request->validated());

        return to_route('admin.special-schedules.index')
            ->with('status', 'Jadwal khusus berhasil ditambahkan.');
    }

    public function update(SpecialScheduleRequest $request, SpecialSchedule $specialSchedule): RedirectResponse
    {
        $specialSchedule->update($request->validated());

        return to_route('admin.special-schedules.index')
            ->with('status', 'Jadwal khusus berhasil diperbarui.');
    }

    public function destroy(SpecialSchedule $specialSchedule): RedirectResponse
    {
        $this->authorize('delete', $specialSchedule);

        $specialSchedule->delete();

        return to_route('admin.special-schedules.index')
            ->with('status', 'Jadwal khusus berhasil dihapus.');
    }
}
