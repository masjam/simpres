<?php

namespace App\Enums;

enum TapResult: string
{
    case AcceptedIn = 'accepted_in';
    case AcceptedOut = 'accepted_out';
    case IgnoredDoubleTap = 'ignored_double_tap';
    case UnknownCard = 'unknown_card';
    case InactiveCard = 'inactive_card';
    case ConflictExcused = 'conflict_excused';
    case HolidayActivity = 'holiday_activity';

    public function label(): string
    {
        return match ($this) {
            self::AcceptedIn => 'Masuk Tercatat',
            self::AcceptedOut => 'Pulang Tercatat',
            self::IgnoredDoubleTap => 'Tap Ganda Diabaikan',
            self::UnknownCard => 'Kartu Tidak Dikenal',
            self::InactiveCard => 'Kartu Nonaktif',
            self::ConflictExcused => 'Konflik Sakit/Izin',
            self::HolidayActivity => 'Kegiatan Hari Libur',
        };
    }
}
