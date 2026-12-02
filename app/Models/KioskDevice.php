<?php

namespace App\Models;

use Database\Factories\KioskDeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class KioskDevice extends Model
{
    /** @use HasFactory<KioskDeviceFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'name',
        'location',
        'token_hash',
        'pairing_code_hash',
        'pairing_code_expires_at',
        'is_active',
        'last_seen_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
        'pairing_code_hash',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'location', 'is_active', 'revoked_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'pairing_code_expires_at' => 'datetime',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
