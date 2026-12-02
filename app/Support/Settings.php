<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Lectura de `system_settings` con caché. La edición llega en la Fase 3. */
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
