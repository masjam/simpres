<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class SchoolSetting extends Model
{
    use LogsActivity;

    protected $fillable = [
        'school_name',
        'school_address',
        'school_phone',
        'principal_name',
        'principal_nip',
        'pdf_paper_size',
        'photo_retention_days',
        'pickup_open_minutes_before_dismissal',
        'pickup_cooldown_minutes',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'school_name',
                'school_address',
                'school_phone',
                'principal_name',
                'principal_nip',
                'pdf_paper_size',
                'photo_retention_days',
                'pickup_open_minutes_before_dismissal',
                'pickup_cooldown_minutes',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'photo_retention_days' => 'integer',
            'pickup_open_minutes_before_dismissal' => 'integer',
            'pickup_cooldown_minutes' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'school_name' => config('app.name', 'Presensi SD'),
            'pdf_paper_size' => 'a4',
            'photo_retention_days' => 90,
            'pickup_open_minutes_before_dismissal' => 30,
            'pickup_cooldown_minutes' => 15,
        ]);
    }
}
