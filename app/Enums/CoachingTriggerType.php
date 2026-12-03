<?php

namespace App\Enums;

enum CoachingTriggerType: string
{
    case EveryLate = 'every_late';
    case CumulativeLate = 'cumulative_late';

    public function label(): string
    {
        return match ($this) {
            self::EveryLate => 'Setiap Terlambat',
            self::CumulativeLate => 'Akumulasi Terlambat',
        };
    }
}
