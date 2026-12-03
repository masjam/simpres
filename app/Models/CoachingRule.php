<?php

namespace App\Models;

use App\Enums\CoachingTriggerType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoachingRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'coaching_type_id',
        'trigger_type',
        'threshold_count',
        'period_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'trigger_type' => CoachingTriggerType::class,
            'threshold_count' => 'integer',
            'period_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<CoachingType, $this> */
    public function coachingType(): BelongsTo
    {
        return $this->belongsTo(CoachingType::class);
    }
}
