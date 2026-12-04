<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'nis',
        'nisn',
        'name',
        'nickname',
        'pronunciation_name',
        'birth_date',
        'gender',
        'photo_path',
        'activation_code_hash',
        'activation_code_expires_at',
        'status',
    ];

    protected $hidden = [
        'activation_code_hash',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nis', 'nisn', 'name', 'nickname', 'pronunciation_name', 'birth_date', 'gender', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'gender' => Gender::class,
            'status' => StudentStatus::class,
            'activation_code_expires_at' => 'datetime',
        ];
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    /** @return HasOne<StudentEnrollment, $this> */
    public function activeEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)->where('is_active', true);
    }

    /** @return HasMany<RfidCard, $this> */
    public function rfidCards(): HasMany
    {
        return $this->hasMany(RfidCard::class);
    }

    /** @return HasOne<RfidCard, $this> */
    public function activeRfidCard(): HasOne
    {
        return $this->hasOne(RfidCard::class)->where('status', RfidCardStatus::Active->value);
    }

    /** @return BelongsToMany<User, $this> */
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_student')
            ->withPivot('relationship')
            ->withTimestamps();
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<Coaching, $this> */
    public function coachings(): HasMany
    {
        return $this->hasMany(Coaching::class);
    }

    /** @return HasMany<CounselingNote, $this> */
    public function counselingNotes(): HasMany
    {
        return $this->hasMany(CounselingNote::class);
    }

    /** @return HasMany<PickupRequest, $this> */
    public function pickupRequests(): HasMany
    {
        return $this->hasMany(PickupRequest::class);
    }
}
