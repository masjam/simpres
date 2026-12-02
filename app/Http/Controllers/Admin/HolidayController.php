<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Holiday\CreateHolidayRangeAction;
use App\Actions\Holiday\SyncIndonesianHolidaysAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HolidayRangeRequest;
use App\Http\Requests\Admin\HolidayRequest;
use App\Http\Requests\Admin\SyncIndonesianHolidaysRequest;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Holiday::class);

        $all = Holiday::query()
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $grouped = [];
        $currentGroup = null;

        foreach ($all as $row) {
            $dateStr = $row->date->format('Y-m-d');
            $isSemesterRange = $row->notes === 'Libur Semester / Rentang Tanggal';

            if (
                $isSemesterRange
                && $currentGroup !== null
                && $currentGroup['notes'] === 'Libur Semester / Rentang Tanggal'
                && $currentGroup['name'] === $row->name
                && $currentGroup['grade_level'] === $row->grade_level
                && CarbonImmutable::parse($currentGroup['end_date'])->addDay()->format('Y-m-d') === $dateStr
            ) {
                $currentGroup['end_date'] = $dateStr;
                $currentGroup['ids'][] = $row->id;

                continue;
            }

            if ($currentGroup !== null) {
                $grouped[] = $currentGroup;
            }

            $currentGroup = [
                'id' => $row->id,
                'ids' => [$row->id],
                'start_date' => $dateStr,
                'end_date' => $dateStr,
                'name' => $row->name,
                'grade_level' => $row->grade_level,
                'notes' => $row->notes,
            ];
        }

        if ($currentGroup !== null) {
            $grouped[] = $currentGroup;
        }

        usort($grouped, fn (array $a, array $b) => strcmp($b['start_date'], $a['start_date']));

        return Inertia::render('Admin/Holidays/Index', [
            'holidays' => [
                'data' => $grouped,
            ],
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

    public function destroy(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->authorize('delete', $holiday);

        $ids = $request->input('ids');
        if (is_array($ids) && $ids !== []) {
            Holiday::query()->whereIn('id', array_map('intval', $ids))->delete();
        } else {
            $holiday->delete();
        }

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
