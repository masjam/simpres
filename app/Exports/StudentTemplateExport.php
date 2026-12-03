<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class StudentTemplateExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings
{
    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'nis',
            'nisn',
            'nama_lengkap',
            'nama_panggilan',
            'ejaan_pengucapan',
            'tanggal_lahir',
            'jenis_kelamin',
            'kelas',
            'uid_rfid',
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [
            ['001234', '0134567890', 'Muhammad Afnan', 'Afnan', 'Afnan', '2017-05-14', 'L', '3C', '0012345678'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
