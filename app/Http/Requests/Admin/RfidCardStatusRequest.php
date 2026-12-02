<?php

namespace App\Http\Requests\Admin;

use App\Enums\RfidCardStatus;
use App\Models\RfidCard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RfidCardStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', RfidCard::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(RfidCardStatus::class)],
        ];
    }
}
