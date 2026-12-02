<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Academic\ActivateAcademicYearAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AcademicYearRequest;
use App\Models\AcademicYear;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', AcademicYear::class);

        return Inertia::render('Admin/AcademicYears/Index', [
            'academicYears' => AcademicYear::query()
                ->withCount(['semesters', 'classrooms'])
                ->orderByDesc('start_date')
                ->paginate(15),
        ]);
    }

    public function store(AcademicYearRequest $request): RedirectResponse
    {
        AcademicYear::query()->create($request->validated());

        return to_route('admin.academic-years.index')
            ->with('status', 'Tahun ajaran berhasil ditambahkan.');
    }

    public function update(AcademicYearRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $academicYear->update($request->validated());

        return to_route('admin.academic-years.index')
            ->with('status', 'Tahun ajaran berhasil diperbarui.');
    }

    public function activate(AcademicYear $academicYear, ActivateAcademicYearAction $action): RedirectResponse
    {
        $this->authorize('update', $academicYear);

        $action->execute($academicYear);

        return to_route('admin.academic-years.index')
            ->with('status', "Tahun ajaran {$academicYear->name} diaktifkan.");
    }

    public function destroy(AcademicYear $academicYear): RedirectResponse
    {
        $this->authorize('delete', $academicYear);

        if ($academicYear->is_active) {
            return back()->withErrors(['academic_year' => 'Tahun ajaran yang sedang aktif tidak dapat dihapus.']);
        }

        $academicYear->delete();

        return to_route('admin.academic-years.index')
            ->with('status', 'Tahun ajaran berhasil dihapus.');
    }
}
