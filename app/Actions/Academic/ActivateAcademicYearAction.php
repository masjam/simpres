<?php

namespace App\Actions\Academic;

use App\Models\AcademicYear;
use Illuminate\Support\Facades\DB;

class ActivateAcademicYearAction
{
    public function execute(AcademicYear $academicYear): void
    {
        DB::transaction(function () use ($academicYear): void {
            AcademicYear::query()->where('id', '!=', $academicYear->id)->update(['is_active' => false]);
            $academicYear->update(['is_active' => true]);
        });
    }
}
