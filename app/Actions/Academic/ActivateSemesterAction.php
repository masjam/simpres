<?php

namespace App\Actions\Academic;

use App\Models\Semester;
use Illuminate\Support\Facades\DB;

class ActivateSemesterAction
{
    public function execute(Semester $semester): void
    {
        DB::transaction(function () use ($semester): void {
            Semester::query()->where('id', '!=', $semester->id)->update(['is_active' => false]);
            $semester->update(['is_active' => true]);
        });
    }
}
