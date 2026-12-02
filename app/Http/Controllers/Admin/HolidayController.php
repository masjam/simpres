<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Holiday\CreateHolidayRangeAction;
use App\Actions\Holiday\SyncIndonesianHolidaysAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HolidayRangeRequest;
use App\Http\Requests\Admin\HolidayRequest;
use App\Http\Requests\Admin\SyncIndonesianHolidaysRequest;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Holiday::class);

        return Inertia::render('Admin/Holidays/Index', [
            'holidays' => Holiday::query()
                ->orderByDesc('date')
                ->paginate(20),
        ]);
    }

    public function store(HolidayRequest $request): RedirectResponse
    {
        Holiday::query()->create($request->validated());

        return to_route('admin.holidays.index')
            ->with('status', 'Hari libur berhasil ditambahkan.');
    }

    public function update(HolidayRequest $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($request->validated());

        return to_route('admin.holidays.index')
            ->with('status', 'Hari libur berhasil diperbarui.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $this->authorize('delete', $holiday);

        $holiday->delete();

        return to_route('admin.holidays.index')
            ->with('status', 'Hari libur berhasil dihapus.');
    }

    public function sync(SyncIndonesianHolidaysRequest $request, SyncIndonesianHolidaysAction $action): RedirectResponse
    {
        $year = $request->integer('year');
        $nationalOnly = $request->boolean('national_only', true);

        $count = $action->execute($year, $nationalOnly);

        return to_route('admin.holidays.index')
            ->with('status', "Berhasil menyinkronkan {$count} hari libur Indonesia tahun {$year}.");
    }

    public function storeRange(HolidayRangeRequest $request, CreateHolidayRangeAction $action): RedirectResponse
    {
        $count = $action->execute(
            $request->string('start_date')->value(),
            $request->string('end_date')->value(),
            $request->string('name')->value(),
            $request->filled('grade_level') ? $request->integer('grade_level') : null,
        );

        return to_route('admin.holidays.index')
            ->with('status', "Berhasil menyimpan {$count} hari libur semester.");
    }
}
