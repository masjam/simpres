<?php

namespace App\Actions\Student;

use App\Enums\Gender;
use App\Enums\RfidCardStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\RfidCard;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PreviewStudentImportAction
{
    /**
     * Parse an Excel/CSV file keeping NIS and NISN as raw text (preserving leading zeros).
     *
     * @return array{
     *     valid_rows: array<int, array<string, mixed>>,
     *     errors: array<int, array{row: int, nis: string, name: string, messages: array<int, string>}>,
     *     total_rows: int
     * }
     */
    public function execute(UploadedFile $file): array
    {
        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        $classrooms = $activeYear !== null
            ? Classroom::query()
                ->where('academic_year_id', $activeYear->id)
                ->pluck('id', 'name')
                ->mapWithKeys(fn (int $id, string $name) => [mb_strtolower(trim($name)) => $id])
            : collect();

        $existingNis = Student::query()->pluck('nis')->flip();
        $activeRfidUids = RfidCard::query()
            ->where('status', RfidCardStatus::Active->value)
            ->pluck('student_id', 'uid');

        $binder = new class extends DefaultValueBinder
        {
            public function bindValue(Cell $cell, mixed $value): bool
            {
                if (in_array($cell->getColumn(), ['A', 'B', 'I'], true) && $value !== null) {
                    $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

                    return true;
                }

                return parent::bindValue($cell, $value);
            }
        };

        Cell::setValueBinder($binder);

        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        $validRows = [];
        $errors = [];
        $seenNis = [];
        $seenRfid = [];
        $totalRows = 0;

        foreach ($rows as $rowIndex => $row) {
            if ($rowIndex === 1) {
                continue;
            }

            $nis = trim((string) ($row['A'] ?? ''));
            $nisn = trim((string) ($row['B'] ?? ''));
            $name = trim((string) ($row['C'] ?? ''));
            $nickname = trim((string) ($row['D'] ?? ''));
            $pronunciationName = trim((string) ($row['E'] ?? ''));
            $rawBirthDate = $row['F'] ?? '';
            $gender = strtoupper(trim((string) ($row['G'] ?? '')));
            $classroomName = trim((string) ($row['H'] ?? ''));
            $rfidUid = trim((string) ($row['I'] ?? ''));

            if ($nis === '' && $name === '' && $classroomName === '' && $rfidUid === '') {
                continue;
            }

            $totalRows++;
            $rowErrors = [];

            if ($nis === '') {
                $rowErrors[] = 'NIS wajib diisi.';
            } elseif (isset($existingNis[$nis])) {
                $rowErrors[] = "NIS {$nis} sudah terdaftar.";
            } elseif (isset($seenNis[$nis])) {
                $rowErrors[] = "NIS {$nis} duplikat di dalam file.";
            }

            if ($name === '') {
                $rowErrors[] = 'Nama lengkap wajib diisi.';
            }

            $birthDate = $this->parseDate($rawBirthDate);
            if ($birthDate === null) {
                $rowErrors[] = 'Tanggal lahir tidak valid (gunakan format YYYY-MM-DD).';
            }

            if (! in_array($gender, [Gender::Male->value, Gender::Female->value], true)) {
                $rowErrors[] = 'Jenis kelamin harus L atau P.';
            }

            $classroomId = null;
            if ($activeYear === null) {
                $rowErrors[] = 'Belum ada tahun ajaran aktif.';
            } elseif ($classroomName === '') {
                $rowErrors[] = 'Nama kelas wajib diisi.';
            } else {
                $classroomId = $classrooms->get(mb_strtolower($classroomName));
                if ($classroomId === null) {
                    $rowErrors[] = "Kelas '{$classroomName}' tidak ditemukan pada tahun ajaran aktif.";
                }
            }

            if ($nis !== '') {
                $seenNis[$nis] = true;
            }

            if ($rfidUid !== '') {
                if (! preg_match('/^\d{10}$/', $rfidUid)) {
                    $rowErrors[] = 'UID kartu RFID harus tepat 10 digit angka (125 kHz).';
                } elseif ($activeRfidUids->has($rfidUid)) {
                    $rowErrors[] = "UID kartu RFID {$rfidUid} sedang aktif digunakan oleh siswa lain.";
                } elseif (isset($seenRfid[$rfidUid])) {
                    $rowErrors[] = "UID kartu RFID {$rfidUid} duplikat di dalam file.";
                }

                $seenRfid[$rfidUid] = true;
            }

            if ($rowErrors !== []) {
                $errors[] = [
                    'row' => $rowIndex,
                    'nis' => $nis,
                    'name' => $name,
                    'messages' => $rowErrors,
                ];

                continue;
            }

            $validRows[] = [
                'row' => $rowIndex,
                'nis' => $nis,
                'nisn' => $nisn !== '' ? $nisn : null,
                'name' => $name,
                'nickname' => $nickname !== '' ? $nickname : null,
                'pronunciation_name' => $pronunciationName !== '' ? $pronunciationName : null,
                'birth_date' => $birthDate,
                'gender' => $gender,
                'classroom_id' => $classroomId,
                'classroom_name' => $classroomName,
                'rfid_uid' => $rfidUid !== '' ? $rfidUid : null,
            ];
        }

        return [
            'valid_rows' => $validRows,
            'errors' => $errors,
            'total_rows' => $totalRows,
        ];
    }

    private function parseDate(mixed $value): ?string
    {
        if (is_numeric($value)) {
            try {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat($format, $str);
                if ($parsed !== false) {
                    return $parsed->format('Y-m-d');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
