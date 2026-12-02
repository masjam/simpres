<?php

namespace App\Enums;

enum LateReasonType: string
{
    case Overslept = 'overslept';
    case Traffic = 'traffic';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Overslept => 'Bangun kesiangan',
            self::Traffic => 'Kendaraan macet',
            self::Other => 'Alasan lain',
        };
    }
}
