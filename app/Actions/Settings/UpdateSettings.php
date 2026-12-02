<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Support\Audit;
use App\Support\CompanyTime;
use App\Support\OpenShifts;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Guarda la configuración de empresa y asistencia con auditoría de valor anterior y nuevo (RF-CFG-01/02). */
final class UpdateSettings
{
    /** Claves editables en la pantalla y su tipo. 'meal_break_enabled' se maneja aparte (§6.1). */
    public const KEYS = [
        'company_name' => 'string',
        'company_location' => 'string',
        'timezone' => 'string',
        'late_tolerance_default_minutes' => 'int',
        'min_minutes_between_punches' => 'int',
        'max_open_shift_hours' => 'int',
        'nip_length' => 'int',
        'nip_max_failed_attempts' => 'int',
        'nip_lock_minutes' => 'int',
        'activation_code_minutes' => 'int',
        'device_ip_restriction_enabled' => 'bool',
        'device_allowed_ips' => 'list',
    ];

    /**
     * @param  array<string, mixed>  $data  valores validados; opcional `meal_break_enabled` (bool) y `meal_break_reason`
     */
    public function handle(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $old = [];
            $new = [];

            foreach (self::KEYS as $key => $type) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }
                $value = match ($type) {
                    'int' => (int) $data[$key],
                    'bool' => (bool) $data[$key],
                    'list' => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $data[$key]) ?: []), fn (string $ip) => $ip !== '')),
                    default => trim((string) $data[$key]),
                };
                $current = Settings::get($key);
                if ($current !== $value) {
                    $old[$key] = $current;
                    $new[$key] = $value;
                    Settings::set($key, $value, Auth::id());
                }
            }

            $reason = null;
            if (array_key_exists('meal_break_enabled', $data) && (bool) $data['meal_break_enabled'] !== Settings::mealBreakEnabled()) {
                $reason = $this->scheduleMealBreakChange((bool) $data['meal_break_enabled'], $data);
                $old['meal_break_enabled'] = Settings::mealBreakEnabled();
                $new['meal_break_enabled'] = (bool) $data['meal_break_enabled'];
            }

            if ($new !== []) {
                Audit::record('settings.updated', null, $old, $new, $reason);
            }
        });
    }

    /**
     * SPEC-03 §6.1: solo el administrador, con confirmación y motivo, sin jornadas abiertas y desde las 00:00 del día siguiente.
     *
     * @param  array<string, mixed>  $data
     */
    private function scheduleMealBreakChange(bool $enabled, array $data): string
    {
        $reason = trim((string) ($data['meal_break_reason'] ?? ''));

        if (empty($data['meal_break_confirm']) || $reason === '') {
            throw ValidationException::withMessages([
                'meal_break_enabled' => 'Para cambiar el registro de comida confirma el cambio y escribe el motivo.',
            ]);
        }

        if (app(OpenShifts::class)->exist()) {
            throw ValidationException::withMessages([
                'meal_break_enabled' => 'No se puede cambiar el registro de comida mientras haya jornadas abiertas.',
            ]);
        }

        // Consolida el valor vigente hoy como base antes de programar el nuevo.
        Settings::set('meal_break_enabled', Settings::mealBreakEnabled(), Auth::id());
        $effective = CompanyTime::now()->addDay()->toDateString();
        Settings::set('meal_break_pending', $enabled, Auth::id());
        Settings::set('meal_break_effective_from', $effective, Auth::id());

        return 'Registro de comida: '.($enabled ? 'activar' : 'desactivar')." a partir del {$effective}. Motivo: {$reason}";
    }
}
