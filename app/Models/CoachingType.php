<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoachingType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CoachingRule, $this> */
    public function rules(): HasMany
    {
        return $this->hasMany(CoachingRule::class);
    }

    /** @return HasMany<Coaching, $this> */
    public function coachings(): HasMany
    {
        return $this->hasMany(Coaching::class);
    }
}
