<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Academic\ActivateSemesterAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SemesterRequest;
use App\Models\AcademicYear;
use App\Models\Semester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SemesterController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Semester::class);

        $query = Semester::query()
            ->with('academicYear:id,name,is_active')
            ->orderByDesc('start_date');

        return Inertia::render('Admin/Semesters/Index', [
            'semesters' => $this->paginateWithPerPage($query, $request, 15),
            'academicYears' => AcademicYear::query()
                ->orderByDesc('start_date')
                ->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(SemesterRequest $request): RedirectResponse
    {
        Semester::query()->create($request->validated());

        return to_route('admin.semesters.index')
            ->with('status', 'Semester berhasil ditambahkan.');
    }

    public function update(SemesterRequest $request, Semester $semester): RedirectResponse
    {
        $semester->update($request->validated());

        return to_route('admin.semesters.index')
            ->with('status', 'Semester berhasil diperbarui.');
    }

    public function activate(Semester $semester, ActivateSemesterAction $action): RedirectResponse
    {
        $this->authorize('update', $semester);

        $action->execute($semester);

        return to_route('admin.semesters.index')
            ->with('status', "Semester {$semester->number} diaktifkan.");
    }

    public function destroy(Semester $semester): RedirectResponse
    {
        $this->authorize('delete', $semester);

        if ($semester->is_active) {
            return back()->withErrors(['semester' => 'Semester yang sedang aktif tidak dapat dihapus.']);
        }

        $semester->delete();

        return to_route('admin.semesters.index')
            ->with('status', 'Semester berhasil dihapus.');
    }
}
