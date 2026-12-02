<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HolidayRequest;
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
}
