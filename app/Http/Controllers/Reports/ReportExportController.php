<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportExportRequest;
use App\Jobs\GenerateReportExportJob;
use App\Models\ReportExport;
use App\Models\SchoolSetting;
use App\Policies\ReportPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function index(Request $request, ReportPolicy $policy): Response
    {
        $user = $request->user();
        abort_unless(
            $policy->viewAttendanceReports($user)
            || $policy->viewLateHistory($user)
            || $policy->viewCoachingRecap($user),
            403,
        );

        $exports = $this->paginateWithPerPage(
            ReportExport::query()
                ->where('user_id', $user->id)
                ->latest('id'),
            $request,
            15,
        );

        return Inertia::render('Reports/Exports', [
            'exports' => $exports,
        ]);
    }

    public function store(ReportExportRequest $request, ReportPolicy $policy): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $type = $validated['type'];

        $authorized = match ($type) {
            'daily', 'monthly' => $policy->viewAttendanceReports($user),
            'late_history' => $policy->viewLateHistory($user),
            'coaching' => $policy->viewCoachingRecap($user),
            default => false,
        };

        abort_unless($authorized, 403);

        $allowedClassroomIds = null;
        $requestedClassroomId = isset($validated['classroom_id']) ? (int) $validated['classroom_id'] : null;

        if (! $policy->viewAllClassrooms($user)) {
            $allowedClassroomIds = $user->homeroomClassrooms()->pluck('id')->all();
            if ($requestedClassroomId !== null) {
                abort_unless(in_array($requestedClassroomId, $allowedClassroomIds, true), 403);
            }
        }

        $filters = [
            'date' => $validated['date'] ?? null,
            'year' => $validated['year'] ?? null,
            'month' => $validated['month'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'classroom_id' => $requestedClassroomId,
            'allowed_classroom_ids' => $allowedClassroomIds,
            'status' => $validated['status'] ?? null,
        ];

        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'format' => $validated['format'],
            'paper_size' => $validated['paper_size'] ?? SchoolSetting::current()->pdf_paper_size,
            'filters' => $filters,
            'status' => 'pending',
        ]);

        GenerateReportExportJob::dispatch($export->id);

        return to_route('reports.exports.index')
            ->with('status', 'Permintaan ekspor telah dimasukkan ke antrean.');
    }

    public function download(Request $request, ReportExport $reportExport): StreamedResponse
    {
        abort_unless($reportExport->user_id === $request->user()->id, 403);
        abort_unless(
            $reportExport->status === 'completed'
            && $reportExport->file_path !== null
            && Storage::disk('local')->exists($reportExport->file_path),
            404,
        );

        return Storage::disk('local')->download(
            $reportExport->file_path,
            $reportExport->file_name ?? basename($reportExport->file_path),
        );
    }
}
