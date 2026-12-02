<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SettingsRequest extends FormRequest
{
    /** Zonas horarias de México (SPEC-03 §6). */
    public const TIMEZONES = [
        'America/Mexico_City' => 'Centro (Ciudad de México)',
        'America/Cancun' => 'Sureste (Quintana Roo)',
        'America/Merida' => 'Centro (Yucatán)',
        'America/Monterrey' => 'Centro (Monterrey)',
        'America/Matamoros' => 'Centro frontera (Matamoros)',
        'America/Chihuahua' => 'Centro (Chihuahua)',
        'America/Ciudad_Juarez' => 'Montaña frontera (Ciudad Juárez)',
        'America/Ojinaga' => 'Centro frontera (Ojinaga)',
        'America/Mazatlan' => 'Pacífico (Mazatlán)',
        'America/Hermosillo' => 'Pacífico (Sonora)',
        'America/Bahia_Banderas' => 'Centro (Bahía de Banderas)',
        'America/Tijuana' => 'Noroeste (Tijuana)',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('settings.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'min:2', 'max:80'],
            'company_location' => ['required', 'string', 'min:2', 'max:80'],
            'timezone' => ['required', Rule::in(array_keys(self::TIMEZONES))],
            'meal_break_enabled' => ['required', 'boolean'],
            'meal_break_confirm' => ['nullable', 'boolean'],
            'meal_break_reason' => ['nullable', 'string', 'max:200'],
            'late_tolerance_default_minutes' => ['required', 'integer', 'between:0,60'],
            'min_minutes_between_punches' => ['required', 'integer', 'between:1,30'],
            'max_open_shift_hours' => ['required', 'integer', 'between:8,24'],
            'nip_length' => ['required', 'integer', 'between:4,8'],
            'nip_max_failed_attempts' => ['required', 'integer', 'between:3,10'],
            'nip_lock_minutes' => ['required', 'integer', 'between:1,60'],
        ];
    }
}
