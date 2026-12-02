<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class HolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('holidays.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Holiday|null $holiday */
        $holiday = $this->route('holiday');

        return [
            'holiday_date' => ['required', 'date', Rule::unique('holidays', 'holiday_date')->ignore($holiday?->id)],
            'name' => ['required', 'string', 'max:150'],
            'is_paid' => ['boolean'],
        ];
    }
}
