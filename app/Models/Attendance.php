<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\LateReasonType;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'student_id',
        'classroom_id',
        'date',
        'status',
        'check_in_at',
        'check_out_at',
        'late_minutes',
        'late_reason_type',
        'late_reason_note',
        'late_excused',
        'late_excused_by',
        'late_excused_at',
        'late_excused_reason',
        'not_checked_out',
        'not_checked_in',
        'not_checked_in_status',
        'not_checked_in_confirmed_by',
        'not_checked_in_confirmed_at',
        'early_leave',
        'early_leave_status',
        'early_leave_confirmed_by',
        'early_leave_confirmed_at',
        'early_leave_note',
        'counts_toward_attendance',
        'is_status_locked',
        'is_check_in_locked',
        'is_check_out_locked',
        'check_in_photo_path',
        'check_out_photo_path',
        'source',
        'notes',
        'attachment_path',
        'recorded_by',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'check_in_at', 'check_out_at', 'late_excused', 'early_leave_status', 'not_checked_in_status', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'status' => AttendanceStatus::class,
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'late_minutes' => 'integer',
            'late_reason_type' => LateReasonType::class,
            'late_excused' => 'boolean',
            'late_excused_at' => 'datetime',
            'not_checked_out' => 'boolean',
            'not_checked_in' => 'boolean',
            'not_checked_in_status' => ConfirmationStatus::class,
            'not_checked_in_confirmed_at' => 'datetime',
            'early_leave' => 'boolean',
            'early_leave_status' => ConfirmationStatus::class,
            'early_leave_confirmed_at' => 'datetime',
            'counts_toward_attendance' => 'boolean',
            'is_status_locked' => 'boolean',
            'is_check_in_locked' => 'boolean',
            'is_check_out_locked' => 'boolean',
            'source' => AttendanceSource::class,
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return HasMany<Coaching, $this> */
    public function coachings(): HasMany
    {
        return $this->hasMany(Coaching::class);
    }
}
