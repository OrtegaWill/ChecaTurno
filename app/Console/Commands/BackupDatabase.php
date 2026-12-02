<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Audit;
use Illuminate\Console\Command;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Volcado propio de la base (H10): comprimido, en almacenamiento privado, con permisos 0600 y retención.
 * Contiene datos personales (LFPDPPP): nunca se publica ni se envía por correo; la copia fuera del
 * servidor la hace el administrador (docs/08-operacion/respaldos-y-restauracion.md).
 * La contraseña viaja por variable de entorno del proceso, no por la línea de comandos.
 */
final class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : Días de retención de los respaldos locales} {--verify : Comprueba que el archivo generado se puede leer y contiene las tablas clave}';

    protected $description = 'Genera un respaldo comprimido de la base de datos';

    /** @var list<string> Tablas que un respaldo válido debe contener. */
    public const REQUIRED_TABLES = ['users', 'employees', 'attendance_records', 'audit_logs'];

    public function handle(): int
    {
        $config = config('database.connections.'.config('database.default'));
        if (! is_array($config) || ! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('El respaldo solo está disponible para MySQL o MariaDB.');

            return self::FAILURE;
        }

        $binary = (new ExecutableFinder)->find('mysqldump') ?? (new ExecutableFinder)->find('mariadb-dump');
        if ($binary === null) {
            return $this->failWith('No se encontró mysqldump en el servidor; use el respaldo del plan de hosting (H10).');
        }

        $dir = storage_path('app/private/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            return $this->failWith('No se pudo crear la carpeta de respaldos.');
        }

        $path = $dir.'/checaturno-'.now()->format('Ymd-His').'.sql.gz';
        $gz = gzopen($path, 'wb9');
        if ($gz === false) {
            return $this->failWith('No se pudo escribir el archivo de respaldo.');
        }
        chmod($path, 0600);

        $process = new Process([
            $binary, '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], (string) $config['database'],
        ], null, ['MYSQL_PWD' => (string) $config['password']], null, 600);
        $process->run(function (string $type, string $data) use ($gz): void {
            if ($type === Process::OUT) {
                gzwrite($gz, $data);
            }
        });
        gzclose($gz);

        if (! $process->isSuccessful()) {
            @unlink($path);

            return $this->failWith('mysqldump terminó con error (código '.$process->getExitCode().').');
        }

        if ($this->option('verify') && ($problem = self::verify($path)) !== null) {
            return $this->failWith("El respaldo no es válido: {$problem}");
        }

        $this->prune((int) $this->option('keep'), $dir);
        Audit::record('backup.created', null, null, ['size_bytes' => filesize($path)], 'Respaldo de la base de datos generado');
        $this->info('Respaldo generado: '.basename($path).' ('.number_format((int) filesize($path) / 1024, 0).' KB).');

        return self::SUCCESS;
    }

    /** Devuelve null si el archivo es legible y contiene las tablas clave; si no, el motivo. */
    public static function verify(string $path): ?string
    {
        $gz = @gzopen($path, 'rb');
        if ($gz === false) {
            return 'no se puede abrir';
        }

        $missing = array_flip(self::REQUIRED_TABLES);
        while (! gzeof($gz) && $missing !== []) {
            $line = gzgets($gz, 65536);
            if ($line === false) {
                break;
            }
            if (preg_match('/^CREATE TABLE `([a-z_]+)`/', $line, $m) === 1) {
                unset($missing[$m[1]]);
            }
        }
        $complete = gzeof($gz) || $missing === [];
        gzclose($gz);

        if ($missing !== []) {
            return $complete ? 'faltan las tablas '.implode(', ', array_keys($missing)) : 'archivo truncado';
        }

        return null;
    }

    private function prune(int $days, string $dir): void
    {
        foreach (glob($dir.'/checaturno-*.sql.gz') ?: [] as $file) {
            if (filemtime($file) < now()->subDays(max($days, 1))->getTimestamp()) {
                @unlink($file);
            }
        }
    }

    private function failWith(string $message): int
    {
        $this->error($message);
        // Alerta administrativa: el dashboard muestra los eventos de seguridad recientes.
        Audit::security('BACKUP_FAILED', null, $message);

        return self::FAILURE;
    }
}
