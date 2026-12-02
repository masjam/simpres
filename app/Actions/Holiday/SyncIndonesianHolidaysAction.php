<?php

namespace App\Actions\Holiday;

use App\Models\Holiday;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SyncIndonesianHolidaysAction
{
    /**
     * Synchronize Indonesian public holidays for a given year idempotently.
     */
    public function execute(int $year, bool $nationalOnly = true): int
    {
        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get('https://api-harilibur.vercel.app/api', [
                    'year' => $year,
                ]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'sync' => 'Gagal terhubung ke layanan kalender libur Indonesia. Periksa koneksi internet server.',
            ]);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw ValidationException::withMessages([
                'sync' => 'Layanan kalender libur Indonesia sedang tidak tersedia atau mengembalikan data tidak valid.',
            ]);
        }

        $items = collect($response->json())
            ->filter(function (mixed $item) use ($nationalOnly): bool {
                if (! is_array($item)) {
                    return false;
                }

                $date = $item['holiday_date'] ?? null;
                $name = $item['holiday_name'] ?? null;

                if (! is_string($date) || ! is_string($name) || trim($name) === '') {
                    return false;
                }

                if ($nationalOnly && array_key_exists('is_national_holiday', $item)) {
                    return (bool) $item['is_national_holiday'];
                }

                return true;
            });

        return DB::transaction(function () use ($items): int {
            $count = 0;

            foreach ($items as $item) {
                $existing = Holiday::query()
                    ->whereDate('date', $item['holiday_date'])
                    ->whereNull('grade_level')
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'name' => trim($item['holiday_name']),
                        'notes' => 'Sinkronisasi Kalender Indonesia',
                    ]);
                } else {
                    Holiday::query()->create([
                        'date' => $item['holiday_date'],
                        'name' => trim($item['holiday_name']),
                        'grade_level' => null,
                        'notes' => 'Sinkronisasi Kalender Indonesia',
                    ]);
                }

                $count++;
            }

            return $count;
        });
    }
}
