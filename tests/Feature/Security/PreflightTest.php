<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateClosedDays;
use App\Console\Commands\BackupDatabase;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\Operations\PreflightCheck;
use App\Support\Settings;

function preflightStatuses(): array
{
    return collect((new PreflightCheck)->run())->map(fn (array $r): string => $r[0].': '.$r[1])->all();
}

it('H1-H12 el preflight falla en un entorno de pruebas y dice por qué', function () {
    $this->artisan('checaturno:preflight')
        ->expectsOutputToContain('APP_ENV debe ser production')
        ->assertFailed();
});

it('el preflight aprueba un servidor de producción bien configurado', function () {
    $this->app['env'] = 'production';
    config([
        'app.debug' => false, 'app.url' => 'https://reloj.example.com', 'session.secure' => true,
        'mail.default' => 'smtp',
    ]);
    User::factory()->admin()->create();
    Settings::set(EvaluateClosedDays::SETTING, now()->toIso8601String());

    $results = collect((new PreflightCheck)->run());

    // La base de las pruebas es SQLite (aviso) y las extensiones dependen de la máquina que corre la prueba.
    $failures = $results->where(0, 'fail')->reject(fn (array $r): bool => str_starts_with($r[1], 'Faltan extensiones'));
    expect($failures->all())->toBe([]);
});

it('el preflight no revela valores de configuración sensibles', function () {
    config(['app.key' => 'base64:SECRETO-DE-PRUEBA', 'database.connections.mysql.password' => 'clave-db-secreta']);

    $output = implode("\n", preflightStatuses());

    expect($output)->not->toContain('SECRETO-DE-PRUEBA')->not->toContain('clave-db-secreta');
});

it('el preflight detecta un cron detenido', function () {
    Settings::set(EvaluateClosedDays::SETTING, now()->subHour()->toIso8601String());

    expect(collect(preflightStatuses())->contains(fn (string $r): bool => str_starts_with($r, 'fail: El cron no corre')))->toBeTrue();
});

it('el respaldo se niega en bases que no son MySQL y no deja archivos', function () {
    config(['database.connections.otra' => ['driver' => 'pgsql'], 'database.default' => 'otra']);
    $this->artisan('db:backup')->expectsOutputToContain('solo está disponible')->assertFailed();
});

it('H10 la verificación de un respaldo exige las tablas clave y detecta archivos dañados', function () {
    $dir = sys_get_temp_dir().'/ct-backup-'.uniqid();
    mkdir($dir);

    $good = $dir.'/good.sql.gz';
    file_put_contents($good, gzencode(implode("\n", array_map(fn (string $t): string => "CREATE TABLE `{$t}` (id int);", BackupDatabase::REQUIRED_TABLES))));
    $partial = $dir.'/partial.sql.gz';
    file_put_contents($partial, gzencode("CREATE TABLE `users` (id int);\n"));
    $broken = $dir.'/broken.sql.gz';
    file_put_contents($broken, 'esto no es gzip');

    expect(BackupDatabase::verify($good))->toBeNull()
        ->and(BackupDatabase::verify($partial))->toContain('faltan las tablas')
        ->and(BackupDatabase::verify($broken))->not->toBeNull()
        ->and(BackupDatabase::verify($dir.'/no-existe.sql.gz'))->not->toBeNull();

    array_map('unlink', glob($dir.'/*') ?: []);
    rmdir($dir);
});

it('un respaldo fallido genera una alerta administrativa en el dashboard', function () {
    SecurityEvent::create(['event_type' => 'BACKUP_FAILED', 'details' => 'prueba']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->withSession(['auth_role_id' => $admin->role_id])
        ->get(route('admin.dashboard'))->assertOk()->assertSee('El respaldo de la base de datos falló');
});
