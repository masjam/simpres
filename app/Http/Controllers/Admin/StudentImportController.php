<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Student\ImportStudentsAction;
use App\Actions\Student\PreviewStudentImportAction;
use App\Exports\StudentTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentImportConfirmRequest;
use App\Http\Requests\Admin\StudentImportPreviewRequest;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentImportController extends Controller
{
    public function index(): Response
    {
        $this->authorize('create', Student::class);

        return Inertia::render('Admin/Students/Import');
    }

    public function template(): BinaryFileResponse
    {
        $this->authorize('create', Student::class);

        return Excel::download(new StudentTemplateExport, 'template-impor-siswa.xlsx');
    }

    public function preview(StudentImportPreviewRequest $request, PreviewStudentImportAction $action): Response
    {
        $result = $action->execute($request->file('file'));

        return Inertia::render('Admin/Students/Import', [
            'preview' => $result,
        ]);
    }

    public function store(StudentImportConfirmRequest $request, ImportStudentsAction $action): RedirectResponse
    {
        $count = $action->execute($request->validated('rows'));

        return to_route('admin.students.index')
            ->with('status', "{$count} siswa berhasil diimpor.");
    }
}
