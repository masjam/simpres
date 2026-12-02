<?php

namespace App\Http\Requests\ParentAuth;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class LinkChildRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::Parent->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nis' => ['required', 'string', 'max:30'],
            'birth_date' => ['required', 'date'],
            'activation_code' => ['required', 'string', 'max:20'],
        ];
    }
}
