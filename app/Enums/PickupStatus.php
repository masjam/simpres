<?php

namespace App\Enums;

enum PickupStatus: string
{
    case Waiting = 'waiting';
    case Called = 'called';
    case PickedUp = 'picked_up';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu',
            self::Called => 'Dipanggil',
            self::PickedUp => 'Sudah Dijemput',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
