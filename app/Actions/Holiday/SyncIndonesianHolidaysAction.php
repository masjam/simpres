<?php

namespace App\Actions\Holiday;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SyncIndonesianHolidaysAction
{
    public const GOOGLE_ICS_URL = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';

    /**
     * Synchronize Indonesian public holidays for a given year from Google Calendar ICS idempotently.
     */
    public function execute(int $year, bool $nationalOnly = true): int
    {
        try {
            $response = Http::timeout(15)->get(self::GOOGLE_ICS_URL);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'sync' => 'Gagal terhubung ke Google Calendar ICS. Periksa koneksi internet server.',
            ]);
        }

        $body = $response->body();

        if (! $response->successful() || ! str_contains($body, 'BEGIN:VCALENDAR')) {
            throw ValidationException::withMessages([
                'sync' => 'Feed Google Calendar ICS tidak tersedia atau mengembalikan format tidak valid.',
            ]);
        }

        $events = $this->parseIcsEvents($body, $year, $nationalOnly);

        return DB::transaction(function () use ($events): int {
            $count = 0;

            foreach ($events as $event) {
                $existing = Holiday::query()
                    ->whereDate('date', $event['date'])
                    ->whereNull('grade_level')
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'name' => $event['summary'],
                        'notes' => 'Sinkronisasi Google Calendar ICS',
                    ]);
                } else {
                    Holiday::query()->create([
                        'date' => $event['date'],
                        'name' => $event['summary'],
                        'grade_level' => null,
                        'notes' => 'Sinkronisasi Google Calendar ICS',
                    ]);
                }

                $count++;
            }

            return $count;
        });
    }

    /**
     * @return array<int, array{date: string, summary: string}>
     */
    private function parseIcsEvents(string $ics, int $year, bool $nationalOnly): array
    {
        // Unfold RFC 5545 folded lines
        $unfolded = preg_replace("/\r?\n[ \t]/", '', $ics) ?? $ics;
        $lines = preg_split("/\r?\n/", $unfolded) ?: [];

        $events = [];
        $inEvent = false;
        $current = ['date' => null, 'summary' => null, 'description' => ''];

        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $inEvent = true;
                $current = ['date' => null, 'summary' => null, 'description' => ''];

                continue;
            }

            if ($line === 'END:VEVENT') {
                if ($inEvent && $current['date'] !== null && $current['summary'] !== null) {
                    $eventYear = (int) substr($current['date'], 0, 4);
                    $isObservance = str_starts_with(mb_strtolower($current['description']), 'perayaan');

                    if ($eventYear === $year && (! $nationalOnly || ! $isObservance)) {
                        $events[$current['date']] = [
                            'date' => $current['date'],
                            'summary' => $current['summary'],
                        ];
                    }
                }

                $inEvent = false;

                continue;
            }

            if (! $inEvent) {
                continue;
            }

            if (preg_match('/^DTSTART(?:;[^:]*)?:(\d{8})/', $line, $matches) === 1) {
                $parsed = CarbonImmutable::createFromFormat('Ymd', $matches[1]);
                if ($parsed !== false) {
                    $current['date'] = $parsed->format('Y-m-d');
                }
            } elseif (str_starts_with($line, 'SUMMARY:')) {
                $current['summary'] = $this->unescapeIcsText(substr($line, 8));
            } elseif (str_starts_with($line, 'DESCRIPTION:')) {
                $current['description'] = $this->unescapeIcsText(substr($line, 12));
            }
        }

        return array_values($events);
    }

    private function unescapeIcsText(string $text): string
    {
        return trim(str_replace(['\,', '\;', '\n', '\N'], [',', ';', "\n", "\n"], $text));
    }
}
