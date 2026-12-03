<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CoachingTypeRequest;
use App\Models\CoachingType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CoachingTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CoachingType::class);

        $types = $this->paginateWithPerPage(
            CoachingType::query()->orderBy('name'),
            $request,
            15,
        );

        return Inertia::render('Admin/CoachingTypes/Index', [
            'coachingTypes' => $types,
        ]);
    }

    public function store(CoachingTypeRequest $request): RedirectResponse
    {
        CoachingType::query()->create($request->validated());

        return to_route('admin.coaching-types.index')
            ->with('status', 'Jenis pembinaan berhasil ditambahkan.');
    }

    public function update(CoachingTypeRequest $request, CoachingType $coachingType): RedirectResponse
    {
        $this->authorize('update', $coachingType);
        $coachingType->update($request->validated());

        return to_route('admin.coaching-types.index')
            ->with('status', 'Jenis pembinaan berhasil diperbarui.');
    }

    public function destroy(CoachingType $coachingType): RedirectResponse
    {
        $this->authorize('delete', $coachingType);
        $coachingType->delete();

        return to_route('admin.coaching-types.index')
            ->with('status', 'Jenis pembinaan berhasil dihapus.');
    }
}
