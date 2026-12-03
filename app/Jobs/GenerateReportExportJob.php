<?php

namespace App\Jobs;

use App\Actions\Reports\CoachingRecapReportAction;
use App\Actions\Reports\DailyAttendanceReportAction;
use App\Actions\Reports\LateHistoryReportAction;
use App\Actions\Reports\MonthlyMatrixReportAction;
use App\Exports\ReportArrayExport;
use App\Models\ReportExport;
use App\Models\SchoolSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

class GenerateReportExportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reportExportId) {}

    public function handle(
        DailyAttendanceReportAction $dailyAction,
        MonthlyMatrixReportAction $monthlyAction,
        LateHistoryReportAction $lateAction,
        CoachingRecapReportAction $coachingAction,
    ): void {
        $export = ReportExport::query()->find($this->reportExportId);
        if ($export === null) {
            return;
        }

        $export->update(['status' => 'processing']);

        try {
            $filters = $export->filters ?? [];
            $classroomId = isset($filters['classroom_id']) && $filters['classroom_id'] !== null
                ? (int) $filters['classroom_id']
                : null;
            $allowedClassroomIds = isset($filters['allowed_classroom_ids']) && is_array($filters['allowed_classroom_ids'])
                ? array_map('intval', $filters['allowed_classroom_ids'])
                : null;

            $built = match ($export->type) {
                'daily' => $this->buildDaily($dailyAction, $filters, $classroomId, $allowedClassroomIds),
                'monthly' => $this->buildMonthly($monthlyAction, $filters, $classroomId, $allowedClassroomIds),
                'late_history' => $this->buildLateHistory($lateAction, $filters, $classroomId, $allowedClassroomIds),
                'coaching' => $this->buildCoaching($coachingAction, $filters, $classroomId, $allowedClassroomIds),
                default => throw new \InvalidArgumentException("Tipe laporan tidak dikenal: {$export->type}"),
            };

            $setting = SchoolSetting::current();
            $paperSize = $export->paper_size ?: $setting->pdf_paper_size ?: 'a4';
            $slug = Str::slug($built['title']);
            $uuid = (string) Str::uuid();

            if ($export->format === 'pdf') {
                $pdf = Pdf::loadView('pdf.report', [
                    'setting' => $setting,
                    'title' => $built['title'],
                    'subtitle' => $built['subtitle'],
                    'headings' => $built['pdf_headings'],
                    'rows' => $built['pdf_rows'],
                    'printedAt' => CarbonImmutable::now('Asia/Jakarta')->format('d/m/Y H:i'),
                ]);

                $paper = $paperSize === 'f4'
                    ? [0, 0, 609.45, 935.43]
                    : 'a4';

                $pdf->setPaper($paper, 'landscape');
                $content = $pdf->output();
                $extension = 'pdf';
            } else {
                $content = Excel::raw(
                    new ReportArrayExport($built['excel_headings'], $built['excel_rows']),
                    ExcelFormat::XLSX,
                );
                $extension = 'xlsx';
            }

            $filePath = "exports/{$export->user_id}/{$uuid}.{$extension}";
            Storage::disk('local')->put($filePath, $content);

            $export->update([
                'status' => 'completed',
                'file_path' => $filePath,
                'file_name' => "{$slug}.{$extension}",
                'completed_at' => now(),
                'error_message' => null,
            ]);
        } catch (\Throwable $e) {
            $export->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array<string, mixed>
     */
    private function buildDaily(
        DailyAttendanceReportAction $action,
        array $filters,
        ?int $classroomId,
        ?array $allowedClassroomIds,
    ): array {
        $date = CarbonImmutable::parse((string) ($filters['date'] ?? 'today'), 'Asia/Jakarta');
        $report = $action->execute($date, $classroomId, $allowedClassroomIds);

        $headings = ['NIS', 'Nama Siswa', 'Kelas', 'Status', 'Masuk', 'Pulang', 'Terlambat (m)', 'Catatan'];
        $excelRows = [];
        $pdfRows = [];

        foreach ($report['rows'] as $row) {
            $excelRows[] = [
                $row['nis'],
                $row['name'],
                $row['classroom_name'],
                $row['status_label'],
                $row['check_in_at'] ?? '-',
                $row['check_out_at'] ?? '-',
                $row['late_minutes'],
                $row['notes'] ?? '-',
            ];

            $pdfRows[] = [
                ['value' => $row['nis']],
                ['value' => $row['name']],
                ['value' => $row['classroom_name']],
                ['value' => $row['status_label']],
                ['value' => $row['check_in_at'] ?? '-', 'class' => 'text-center'],
                ['value' => $row['check_out_at'] ?? '-', 'class' => 'text-center'],
                ['value' => $row['late_minutes'], 'class' => 'text-center'],
                ['value' => $row['notes'] ?? '-'],
            ];
        }

        return [
            'title' => 'Laporan Presensi Harian',
            'subtitle' => "Tanggal: {$report['date']}",
            'excel_headings' => $headings,
            'excel_rows' => $excelRows,
            'pdf_headings' => array_map(fn (string $h) => ['label' => $h], $headings),
            'pdf_rows' => $pdfRows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array<string, mixed>
     */
    private function buildMonthly(
        MonthlyMatrixReportAction $action,
        array $filters,
        ?int $classroomId,
        ?array $allowedClassroomIds,
    ): array {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $year = (int) ($filters['year'] ?? $now->year);
        $month = (int) ($filters['month'] ?? $now->month);
        $report = $action->execute($year, $month, $classroomId, $allowedClassroomIds);

        $excelHeadings = ['NIS', 'Nama Siswa', 'Kelas'];
        $pdfHeadings = [
            ['label' => 'NIS'],
            ['label' => 'Nama'],
            ['label' => 'Kelas'],
        ];

        foreach ($report['days'] as $day) {
            $excelHeadings[] = (string) $day['day'];
            $pdfHeadings[] = [
                'label' => (string) $day['day'],
                'class' => $day['is_holiday'] ? 'text-center holiday' : 'text-center',
            ];
        }

        foreach (['H', 'T', 'S', 'I', 'A', '%'] as $summaryCol) {
            $excelHeadings[] = $summaryCol;
            $pdfHeadings[] = ['label' => $summaryCol, 'class' => 'text-center'];
        }

        $excelRows = [];
        $pdfRows = [];

        foreach ($report['rows'] as $row) {
            $excelRow = [$row['nis'], $row['name'], $row['classroom_name']];
            $pdfRow = [
                ['value' => $row['nis']],
                ['value' => $row['name']],
                ['value' => $row['classroom_name']],
            ];

            foreach ($report['days'] as $day) {
                $cell = $row['cells'][$day['day']] ?? ['code' => '-'];
                $excelRow[] = $cell['code'];
                $pdfRow[] = [
                    'value' => $cell['code'],
                    'class' => $day['is_holiday'] ? 'text-center holiday' : 'text-center',
                ];
            }

            $totals = $row['totals'];
            foreach ([$totals['present'], $totals['late'], $totals['sick'], $totals['excused'], $totals['absent'], "{$row['attendance_rate']}%"] as $val) {
                $excelRow[] = $val;
                $pdfRow[] = ['value' => $val, 'class' => 'text-center'];
            }

            $excelRows[] = $excelRow;
            $pdfRows[] = $pdfRow;
        }

        return [
            'title' => 'Matriks Presensi Bulanan',
            'subtitle' => "{$report['month_label']} (Hari Efektif: {$report['effective_school_days']})",
            'excel_headings' => $excelHeadings,
            'excel_rows' => $excelRows,
            'pdf_headings' => $pdfHeadings,
            'pdf_rows' => $pdfRows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array<string, mixed>
     */
    private function buildLateHistory(
        LateHistoryReportAction $action,
        array $filters,
        ?int $classroomId,
        ?array $allowedClassroomIds,
    ): array {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $start = CarbonImmutable::parse((string) ($filters['start_date'] ?? $now->startOfMonth()->toDateString()), 'Asia/Jakarta');
        $end = CarbonImmutable::parse((string) ($filters['end_date'] ?? $now->toDateString()), 'Asia/Jakarta');
        $report = $action->execute($start, $end, $classroomId, $allowedClassroomIds);

        $headings = ['NIS', 'Nama Siswa', 'Kelas', 'Jumlah Terlambat', 'Total Menit', 'Dikecualikan', 'Terakhir Terlambat'];
        $excelRows = [];
        $pdfRows = [];

        foreach ($report['rows'] as $row) {
            $excelRows[] = [
                $row['nis'],
                $row['name'],
                $row['classroom_name'],
                $row['late_count'],
                $row['total_minutes'],
                $row['excused_count'],
                $row['last_late_date'],
            ];
            $pdfRows[] = [
                ['value' => $row['nis']],
                ['value' => $row['name']],
                ['value' => $row['classroom_name']],
                ['value' => $row['late_count'], 'class' => 'text-center'],
                ['value' => $row['total_minutes'], 'class' => 'text-center'],
                ['value' => $row['excused_count'], 'class' => 'text-center'],
                ['value' => $row['last_late_date'], 'class' => 'text-center'],
            ];
        }

        return [
            'title' => 'Laporan Riwayat Keterlambatan',
            'subtitle' => "Periode: {$report['start_date']} s.d. {$report['end_date']}",
            'excel_headings' => $headings,
            'excel_rows' => $excelRows,
            'pdf_headings' => array_map(fn (string $h) => ['label' => $h], $headings),
            'pdf_rows' => $pdfRows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>|null  $allowedClassroomIds
     * @return array<string, mixed>
     */
    private function buildCoaching(
        CoachingRecapReportAction $action,
        array $filters,
        ?int $classroomId,
        ?array $allowedClassroomIds,
    ): array {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $start = CarbonImmutable::parse((string) ($filters['start_date'] ?? $now->startOfMonth()->toDateString()), 'Asia/Jakarta');
        $end = CarbonImmutable::parse((string) ($filters['end_date'] ?? $now->toDateString()), 'Asia/Jakarta');
        $status = isset($filters['status']) ? (string) $filters['status'] : null;
        $report = $action->execute($start, $end, $classroomId, $allowedClassroomIds, $status);

        $headings = ['Tanggal', 'NIS', 'Nama Siswa', 'Kelas', 'Kegiatan', 'Status', 'Petugas', 'Catatan'];
        $excelRows = [];
        $pdfRows = [];

        foreach ($report['rows'] as $row) {
            $excelRows[] = [
                $row['scheduled_date'],
                $row['nis'],
                $row['student_name'],
                $row['classroom_name'],
                $row['coaching_type_name'],
                $row['status_label'],
                $row['handler_name'],
                $row['notes'] ?? '-',
            ];
            $pdfRows[] = [
                ['value' => $row['scheduled_date'], 'class' => 'text-center'],
                ['value' => $row['nis']],
                ['value' => $row['student_name']],
                ['value' => $row['classroom_name']],
                ['value' => $row['coaching_type_name']],
                ['value' => $row['status_label']],
                ['value' => $row['handler_name']],
                ['value' => $row['notes'] ?? '-'],
            ];
        }

        return [
            'title' => 'Laporan Rekap Pembinaan',
            'subtitle' => "Periode: {$report['start_date']} s.d. {$report['end_date']}",
            'excel_headings' => $headings,
            'excel_rows' => $excelRows,
            'pdf_headings' => array_map(fn (string $h) => ['label' => $h], $headings),
            'pdf_rows' => $pdfRows,
        ];
    }
}
