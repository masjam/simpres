<?php

namespace App\Http\Requests\Admin;

use App\Enums\CoachingTriggerType;
use App\Models\CoachingRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CoachingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CoachingRule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'coaching_type_id' => ['required', 'integer', 'exists:coaching_types,id'],
            'trigger_type' => ['required', Rule::enum(CoachingTriggerType::class)],
            'threshold_count' => ['required', 'integer', 'min:1', 'max:100'],
            'period_days' => ['required', 'integer', 'min:1', 'max:365'],
            'is_active' => ['boolean'],
        ];
    }
}
