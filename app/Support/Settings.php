<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Lectura y escritura de `system_settings` con caché (se invalida al guardar: RF-CFG-01). */
final class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('system_settings', 300, function (): array {
            if (! Schema::hasTable('system_settings')) {
                return [];
            }

            return SystemSetting::all()
                ->mapWithKeys(fn (SystemSetting $s) => [$s->setting_key => self::cast($s)])
                ->all();
        });

        return $all[$key] ?? $default;
    }

    /** @param  string|int|bool|array<mixed>  $value */
    public static function set(string $key, mixed $value, ?int $userId = null): void
    {
        $existing = SystemSetting::where('setting_key', $key)->first();
        $type = $existing->value_type ?? match (true) {
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_array($value) => 'json',
            default => 'string',
        };

        $stored = match ($type) {
            'bool' => $value ? '1' : '0',
            'json' => (string) json_encode($value),
            default => (string) $value,
        };

        SystemSetting::updateOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $stored, 'value_type' => $type, 'updated_by_user_id' => $userId],
        );
        self::flush();
    }

    /**
     * Registro de comida vigente hoy (SPEC-03 §6.1). Un cambio programado se aplica desde las 00:00
     * local de su fecha efectiva; ninguna jornada mezcla esquemas.
     */
    public static function mealBreakEnabled(): bool
    {
        $pending = self::get('meal_break_pending');
        $from = self::get('meal_break_effective_from');

        if ($pending !== null && $pending !== '' && $from && CompanyTime::now()->toDateString() >= $from) {
            return (bool) (int) $pending;
        }

        return (bool) self::get('meal_break_enabled', false);
    }

    public static function flush(): void
    {
        Cache::forget('system_settings');
    }

    private static function cast(SystemSetting $setting): mixed
    {
        return match ($setting->value_type) {
            'int' => (int) $setting->setting_value,
            'bool' => (bool) (int) $setting->setting_value,
            'json' => json_decode($setting->setting_value, true),
            default => $setting->setting_value,
        };
    }
}
