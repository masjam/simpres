<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ActivationCodesExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings
{
    /**
     * @param  array<int, array{nis: string, name: string, birth_date: string, classroom: string, code: string, expires_at: string}>  $rows
     */
    public function __construct(private array $rows) {}

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['NIS', 'Nama Siswa', 'Tanggal Lahir', 'Kelas', 'Kode Aktivasi (Sekali Pakai)', 'Berlaku Hingga'];
    }

    /** @return array<int, array<int, string>> */
    public function array(): array
    {
        return array_map(fn (array $r) => [
            $r['nis'],
            $r['name'],
            $r['birth_date'],
            $r['classroom'],
            $r['code'],
            $r['expires_at'],
        ], $this->rows);
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
