<?php

namespace App\Models;

use App\Enums\TapResult;
use Database\Factories\TapLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TapLog extends Model
{
    /** @use HasFactory<TapLogFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid',
        'student_id',
        'uid',
        'tapped_at',
        'received_at',
        'clock_offset_seconds',
        'is_suspicious_time',
        'kiosk_device_id',
        'photo_path',
        'result',
    ];

    protected function casts(): array
    {
        return [
            'tapped_at' => 'datetime',
            'received_at' => 'datetime',
            'clock_offset_seconds' => 'integer',
            'is_suspicious_time' => 'boolean',
            'result' => TapResult::class,
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<KioskDevice, $this> */
    public function kioskDevice(): BelongsTo
    {
        return $this->belongsTo(KioskDevice::class);
    }
}
