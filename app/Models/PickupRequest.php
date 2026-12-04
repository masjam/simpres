<?php

namespace App\Models;

use App\Enums\PickupStatus;
use Database\Factories\PickupRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupRequest extends Model
{
    /** @use HasFactory<PickupRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'student_id',
        'parent_id',
        'status',
        'requested_at',
        'called_at',
        'picked_up_at',
        'confirmed_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => PickupStatus::class,
            'requested_at' => 'datetime',
            'called_at' => 'datetime',
            'picked_up_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
