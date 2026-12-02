<?php

namespace App\Http\Requests\Admin;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HolidayRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Holiday::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'name' => ['required', 'string', 'max:120'],
            'grade_level' => ['nullable', 'integer', 'between:1,6'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $start = CarbonImmutable::parse($this->string('start_date')->value());
                $end = CarbonImmutable::parse($this->string('end_date')->value());

                if ($start->diffInDays($end) > 60) {
                    $validator->errors()->add('end_date', 'Rentang libur semester maksimal 60 hari.');
                }
            },
        ];
    }
}
