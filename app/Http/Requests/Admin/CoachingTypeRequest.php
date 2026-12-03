<?php

namespace App\Http\Requests\Admin;

use App\Models\CoachingType;
use Illuminate\Foundation\Http\FormRequest;

class CoachingTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CoachingType::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }
}
