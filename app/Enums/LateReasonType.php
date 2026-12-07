<?php

namespace App\Enums;

enum LateReasonType: string
{
    case Traffic = 'traffic';
    case VehicleTrouble = 'vehicle_trouble';
    case Overslept = 'overslept';
    case ParentErrand = 'parent_errand';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Traffic => 'Macet',
            self::VehicleTrouble => 'Kendaraan bermasalah',
            self::Overslept => 'Kesiangan',
            self::ParentErrand => 'Ortu ada keperluan',
            self::Other => 'Lainnya',
        };
    }
}
