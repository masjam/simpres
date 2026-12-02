<?php

namespace App\Enums;

enum AttendanceSource: string
{
    case Kiosk = 'kiosk';
    case Manual = 'manual';
    case Job = 'job';

    public function label(): string
    {
        return match ($this) {
            self::Kiosk => 'Kiosk',
            self::Manual => 'Input Manual',
            self::Job => 'Otomatis Sistem',
        };
    }
}
