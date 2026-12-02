<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Actions\Attendance\EvaluateClosedDays;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Lista de verificación de despliegue (docs/08-operacion/despliegue-hostinger.md, H1 a H12).
 * Cada resultado es [estado, texto]; el estado es 'ok', 'warn' (revisar) o 'fail' (bloquea la liberación).
 * Nunca imprime valores de configuración sensibles, solo si cumplen o no.
 */
final class PreflightCheck
{
    /** @var list<string> Extensiones PHP requeridas (H2). */
    public const EXTENSIONS = ['mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'bcmath', 'curl', 'zip', 'gd'];

    /** @return list<array{0: 'ok'|'warn'|'fail', 1: string}> */
    public function run(): array
    {
        return [
            $this->php(),
            $this->extensions(),
            $this->environment(),
            $this->debug(),
            $this->https(),
            $this->secureCookie(),
            $this->timezone(),
            $this->writable(),
            $this->database(),
            $this->migrations(),
            $this->admin(),
            $this->cron(),
            $this->mail(),
        ];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function php(): array
    {
        return version_compare(PHP_VERSION, '8.3.0', '>=')
            ? ['ok', 'PHP '.PHP_VERSION.' (H1)']
            : ['fail', 'PHP '.PHP_VERSION.': se requiere 8.3 o superior (H1)'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function extensions(): array
    {
        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $e): bool => ! extension_loaded($e)));

        return $missing === []
            ? ['ok', 'Extensiones PHP completas (H2)']
            : ['fail', 'Faltan extensiones PHP: '.implode(', ', $missing).' (H2)'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function environment(): array
    {
        return app()->environment('production')
            ? ['ok', 'APP_ENV=production']
            : ['fail', 'APP_ENV debe ser production'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function debug(): array
    {
        return config('app.debug') === false
            ? ['ok', 'APP_DEBUG desactivado']
            : ['fail', 'APP_DEBUG debe ser false: muestra rutas, consultas y datos en los errores'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function https(): array
    {
        return str_starts_with((string) config('app.url'), 'https://')
            ? ['ok', 'APP_URL usa HTTPS (H7)']
            : ['fail', 'APP_URL debe empezar con https:// (H7); sin HTTPS no se activa el reloj'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function secureCookie(): array
    {
        return config('session.secure') === true
            ? ['ok', 'Cookie de sesión con atributo Secure']
            : ['fail', 'Defina SESSION_SECURE_COOKIE=true'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function timezone(): array
    {
        if (config('app.timezone') !== 'UTC') {
            return ['fail', 'app.timezone debe ser UTC (la zona de la empresa es un ajuste)'];
        }

        try {
            $zone = (string) Settings::get('timezone', 'America/Mexico_City');
            new \DateTimeZone($zone);
        } catch (Throwable) {
            return ['fail', 'El ajuste timezone de la empresa no es una zona válida'];
        }

        return ['ok', "Hora del servidor en UTC; zona de la empresa {$zone} (D-5)"];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function writable(): array
    {
        $bad = array_values(array_filter(
            [storage_path('logs'), storage_path('framework'), base_path('bootstrap/cache')],
            fn (string $path): bool => ! is_writable($path),
        ));

        return $bad === []
            ? ['ok', 'storage y bootstrap/cache con permiso de escritura']
            : ['fail', 'Sin permiso de escritura en: '.implode(', ', array_map(basename(...), $bad))];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function database(): array
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            return ['fail', 'No hay conexión con la base de datos (H5)'];
        }

        $driver = DB::connection()->getDriverName();

        return in_array($driver, ['mysql', 'mariadb'], true)
            ? ['ok', "Base de datos conectada ({$driver}) (H5)"]
            : ['warn', "La base usa {$driver}; producción debe ser MySQL o MariaDB (H5)"];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function migrations(): array
    {
        try {
            if (! Schema::hasTable('migrations')) {
                return ['fail', 'No se han ejecutado las migraciones'];
            }
            $ran = DB::table('migrations')->pluck('migration')->all();
            $files = collect(glob(database_path('migrations/*.php')) ?: [])
                ->map(fn (string $f): string => basename($f, '.php'));
            $pending = $files->reject(fn (string $name): bool => in_array($name, $ran, true));
        } catch (Throwable) {
            return ['fail', 'No se pudo leer el estado de las migraciones'];
        }

        return $pending->isEmpty()
            ? ['ok', 'Migraciones al día']
            : ['fail', 'Migraciones pendientes: '.$pending->count().' (php artisan migrate --force)'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function admin(): array
    {
        try {
            $has = User::query()->whereHas('role', fn ($q) => $q->where('name', 'ADMIN'))->where('is_active', true)->exists();
        } catch (Throwable) {
            return ['fail', 'No se pudo comprobar el administrador'];
        }

        return $has
            ? ['ok', 'Existe al menos un administrador activo']
            : ['fail', 'No hay administrador activo (php artisan checaturno:create-admin)'];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function cron(): array
    {
        try {
            $last = Settings::get(EvaluateClosedDays::SETTING);
        } catch (Throwable) {
            return ['warn', 'No se pudo leer la última ejecución del cron (H4)'];
        }

        if (! is_string($last) || $last === '') {
            return ['warn', 'El cierre diario aún no se ha ejecutado: configure el cron cada minuto (H4)'];
        }

        $minutes = (int) abs(CarbonImmutable::parse($last)->diffInMinutes(now()));

        return $minutes <= 10
            ? ['ok', "Cron activo: última evaluación hace {$minutes} min (H4)"]
            : ['fail', "El cron no corre: la última evaluación fue hace {$minutes} min (H4)"];
    }

    /** @return array{0: 'ok'|'warn'|'fail', 1: string} */
    private function mail(): array
    {
        return in_array(config('mail.default'), ['log', 'array'], true)
            ? ['warn', 'El correo no sale (MAIL_MAILER=log): la recuperación de contraseña no funcionará (H9)']
            : ['ok', 'Correo saliente configurado (H9)'];
    }
}
