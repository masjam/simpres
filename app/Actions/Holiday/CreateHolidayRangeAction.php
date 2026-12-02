<?php

namespace App\Actions\Holiday;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class CreateHolidayRangeAction
{
    /**
     * Create or update holiday entries across a date range (e.g., semester break).
     */
    public function execute(
        string $startDate,
        string $endDate,
        string $name,
        ?int $gradeLevel = null,
    ): int {
        $period = CarbonPeriod::create(
            CarbonImmutable::parse($startDate),
            CarbonImmutable::parse($endDate),
        );

        return DB::transaction(function () use ($period, $name, $gradeLevel): int {
            $count = 0;

            foreach ($period as $date) {
                $formatted = $date->format('Y-m-d');

                $existing = Holiday::query()
                    ->whereDate('date', $formatted)
                    ->when(
                        $gradeLevel === null,
                        fn ($q) => $q->whereNull('grade_level'),
                        fn ($q) => $q->where('grade_level', $gradeLevel),
                    )
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'name' => $name,
                        'notes' => 'Libur Semester / Rentang Tanggal',
                    ]);
                } else {
                    Holiday::query()->create([
                        'date' => $formatted,
                        'name' => $name,
                        'grade_level' => $gradeLevel,
                        'notes' => 'Libur Semester / Rentang Tanggal',
                    ]);
                }

                $count++;
            }

            return $count;
        });
    }
}
