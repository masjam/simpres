<?php

namespace App\Models;

use App\Enums\CoachingStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Coaching extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'student_id',
        'attendance_id',
        'coaching_type_id',
        'scheduled_date',
        'status',
        'notes',
        'handled_by',
        'completed_at',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'notes', 'handled_by', 'completed_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date:Y-m-d',
            'status' => CoachingStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /** @return BelongsTo<CoachingType, $this> */
    public function coachingType(): BelongsTo
    {
        return $this->belongsTo(CoachingType::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
