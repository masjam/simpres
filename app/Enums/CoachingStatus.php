<?php

namespace App\Enums;

enum CoachingStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Absent = 'absent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Completed => 'Selesai',
            self::Absent => 'Tidak Hadir',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
