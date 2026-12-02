<?php

declare(strict_types=1);

use App\Support\Reports\ReportCatalog;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/*
 * Fase 8, CA-ROL-06: barrido de TODAS las rutas autenticadas del sistema.
 * La expectativa por permiso es la matriz escrita a mano en PermissionMatrixTest (independiente de config/permissions.php).
 * Se omite SubstituteBindings: el permiso se evalúa antes de tocar datos, y así cada ruta prueba solo su autorización.
 */

/** Permiso(s) que debe exigir cada ruta autenticada, escrito a mano (se revisa con SPEC-01 §2 al agregar rutas). */
const EXPECTED_ROUTE_PERMISSIONS = [
    'account.password' => ['account.manage'],
    'account.show' => ['account.manage'],
    'admin.assignments.close' => ['schedules.manage'],
    'admin.assignments.store' => ['schedules.manage'],
    'admin.audit.index' => ['audit.view'],
    'admin.balances.adjust' => ['balances.manage'],
    'admin.balances.index' => ['balances.manage'],
    'admin.balances.show' => ['balances.manage'],
    'admin.catalogs.destroy' => ['catalogs.manage'],
    'admin.catalogs.index' => ['catalogs.manage'],
    'admin.catalogs.store' => ['catalogs.manage'],
    'admin.catalogs.update' => ['catalogs.manage'],
    'admin.dashboard' => ['dashboard.admin'],
    'admin.devices.code' => ['devices.manage'],
    'admin.devices.disable' => ['devices.manage'],
    'admin.devices.enable' => ['devices.manage'],
    'admin.devices.index' => ['devices.manage'],
    'admin.devices.network' => ['devices.manage'],
    'admin.devices.review' => ['devices.manage'],
    'admin.devices.revoke' => ['devices.manage'],
    'admin.devices.show' => ['devices.manage'],
    'admin.devices.store' => ['devices.manage'],
    'admin.employees.create' => ['employees.manage'],
    'admin.employees.destroy' => ['employees.manage'],
    'admin.employees.edit' => ['employees.manage'],
    'admin.employees.index' => ['employees.manage'],
    'admin.employees.nip.reset' => ['employees.manage'],
    'admin.employees.nip.unlock' => ['employees.manage'],
    'admin.employees.show' => ['employees.manage'],
    'admin.employees.store' => ['employees.manage'],
    'admin.employees.update' => ['employees.manage'],
    'admin.holidays.destroy' => ['holidays.manage'],
    'admin.holidays.index' => ['holidays.manage'],
    'admin.holidays.seed' => ['holidays.manage'],
    'admin.holidays.store' => ['holidays.manage'],
    'admin.holidays.update' => ['holidays.manage'],
    'admin.schedules.create' => ['schedules.manage'],
    'admin.schedules.duplicate' => ['schedules.manage'],
    'admin.schedules.edit' => ['schedules.manage'],
    'admin.schedules.index' => ['schedules.manage'],
    'admin.schedules.store' => ['schedules.manage'],
    'admin.schedules.update' => ['schedules.manage'],
    'admin.security-events.index' => ['audit.view'],
    'admin.settings.edit' => ['settings.manage'],
    'admin.settings.update' => ['settings.manage'],
    'admin.users.create' => ['users.manage'],
    'admin.users.edit' => ['users.manage'],
    'admin.users.index' => ['users.manage'],
    'admin.users.store' => ['users.manage'],
    'admin.users.update' => ['users.manage'],
    'corrections.approve' => ['corrections.propose', 'corrections.approve'],
    'corrections.day' => ['corrections.propose'],
    'corrections.index' => ['corrections.propose'],
    'corrections.reject' => ['corrections.propose', 'corrections.approve'],
    'corrections.search' => ['corrections.propose'],
    'corrections.store' => ['corrections.propose'],
    'incidents.create' => ['incidents.view', 'incidents.create'],
    'incidents.index' => ['incidents.view'],
    'incidents.justify' => ['incidents.view', 'incidents.review'],
    'incidents.reject' => ['incidents.view', 'incidents.review'],
    'incidents.show' => ['incidents.view'],
    'incidents.store' => ['incidents.view', 'incidents.create'],
    'me.home' => ['self.view'],
    'me.permissions.cancel' => ['requests.create', 'requests.cancel'],
    'me.permissions.index' => ['requests.create'],
    'me.permissions.store' => ['requests.create'],
    'me.records' => ['self.view'],
    'me.vacations.cancel' => ['requests.create', 'requests.cancel'],
    'me.vacations.index' => ['requests.create'],
    'me.vacations.store' => ['requests.create'],
    'reports.export' => ['reports.view', 'reports.export'],
    'reports.index' => ['reports.view'],
    'reports.show' => ['reports.view'],
    'requests.index' => ['requests.review'],
    'requests.permissions.approve' => ['requests.review'],
    'requests.permissions.reject' => ['requests.review'],
    'requests.vacations.approve' => ['requests.review'],
    'requests.vacations.cancel' => ['requests.review'],
    'requests.vacations.reject' => ['requests.review'],
    'team.dashboard' => ['dashboard.team'],
    'team.employees.index' => ['dashboard.team', 'employees.view'],
    'team.employees.show' => ['dashboard.team', 'employees.view'],
    'vacation-calendar' => ['requests.review'],
];

/** @return list<LaravelRoute> Rutas del grupo `auth` (excluye invitados, reloj público y rutas internas del framework). */
function authenticatedRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $r): bool => in_array('auth', $r->gatherMiddleware(), true))
        ->values()
        ->all();
}

/** @return list<string> Permisos exigidos por la ruta (`can:xxx`). */
function permissionsOf(LaravelRoute $route): array
{
    return collect($route->gatherMiddleware())
        ->filter(fn ($m): bool => is_string($m) && str_starts_with($m, 'can:'))
        ->map(fn (string $m): string => substr($m, 4))
        ->values()
        ->all();
}

function urlFor(LaravelRoute $route): string
{
    $uri = preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => match ($m[1]) {
        'date' => '2026-01-05',
        'type' => 'departamentos',
        'key' => (string) array_key_first(ReportCatalog::all()),
        default => '1',
    }, $route->uri());

    return '/'.ltrim((string) $uri, '/');
}

it('toda ruta autenticada declara al menos un permiso (salvo inicio y salida)', function () {
    $unprotected = collect(authenticatedRoutes())
        ->filter(fn (LaravelRoute $r): bool => permissionsOf($r) === [])
        ->map(fn (LaravelRoute $r): string => $r->methods()[0].' '.$r->uri())
        ->values()->all();

    expect($unprotected)->toEqualCanonicalizing(['GET /', 'POST salir']);
});

it('cada ruta exige exactamente el permiso que la especificación le asigna', function () {
    $actual = collect(authenticatedRoutes())
        ->mapWithKeys(fn (LaravelRoute $r): array => [$r->getName() => permissionsOf($r)])
        ->reject(fn (array $p): bool => $p === [])
        ->sortKeys()->all();
    $expected = EXPECTED_ROUTE_PERMISSIONS;
    ksort($expected);

    expect($actual)->toBe($expected);
});

it('todo permiso usado en rutas existe en la matriz esperada', function () {
    $used = collect(authenticatedRoutes())->flatMap(fn (LaravelRoute $r): array => permissionsOf($r))->unique()->all();

    expect(array_diff($used, array_keys(EXPECTED_MATRIX)))->toBe([]);
});

it('CA-ROL-06 ninguna ruta autenticada responde a un rol sin el permiso', function (int $roleIndex) {
    $user = userWithRole($roleIndex);
    $this->withoutMiddleware(SubstituteBindings::class);
    $this->actingAs($user)->withSession(['auth_role_id' => $user->role_id]);

    $checked = 0;
    $failures = [];
    foreach (authenticatedRoutes() as $route) {
        $needed = permissionsOf($route);
        $denied = array_filter($needed, fn (string $p): bool => EXPECTED_MATRIX[$p][$roleIndex] === false);
        if ($denied === []) {
            continue;
        }

        $method = in_array('GET', $route->methods(), true) ? 'GET' : $route->methods()[0];
        $status = $this->call($method, urlFor($route))->getStatusCode();
        $checked++;
        if ($status !== 403) {
            $failures[] = "{$method} {$route->uri()} => {$status} (permisos: ".implode(', ', $needed).')';
        }
    }

    expect($failures)->toBe([]);
    if ($roleIndex > 0) {
        expect($checked)->toBeGreaterThan(20);
    }
})->with('roles');

it('un invitado nunca llega a una ruta autenticada', function () {
    $this->withoutMiddleware(SubstituteBindings::class);

    $failures = [];
    foreach (authenticatedRoutes() as $route) {
        $method = in_array('GET', $route->methods(), true) ? 'GET' : $route->methods()[0];
        $response = $this->call($method, urlFor($route));
        if ($response->getStatusCode() !== 302 || ! str_ends_with((string) $response->headers->get('Location'), '/entrar')) {
            $failures[] = "{$method} {$route->uri()} => {$response->getStatusCode()}";
        }
    }

    expect($failures)->toBe([]);
});

it('las rutas del reloj rechazan a un navegador sin equipo autorizado', function () {
    foreach (['clock.show', 'clock.header', 'clock.time'] as $name) {
        expect($this->get(route($name))->getStatusCode())->toBeIn([302, 403, 404]);
    }
    expect($this->postJson(route('clock.punch'), ['employee_number' => '1', 'nip' => '123456'])->getStatusCode())->toBeIn([302, 403, 404]);
});

it('ninguna ruta de la aplicación acepta una hora enviada por el navegador', function () {
    // CLAUDE.md: la hora de una checada la genera siempre el servidor.
    foreach (Route::getRoutes()->getRoutes() as $route) {
        expect($route->uri())->not->toContain('{time}')->not->toContain('{hora}');
    }
    $source = file_get_contents(app_path('Http/Controllers/ClockController.php'));
    expect($source)->not->toMatch('/request\(\)->(input|get)\(\s*[\'"](punched_at|time|hora)[\'"]/')
        ->and($source)->not->toMatch('/\$request->(input|get|date|string)\(\s*[\'"](punched_at|time|hora)[\'"]/');
});

it('las rutas de usuario que aceptan un usuario no autenticado son solo las esperadas', function () {
    $public = collect(Route::getRoutes()->getRoutes())
        ->reject(fn (LaravelRoute $r): bool => in_array('auth', $r->gatherMiddleware(), true))
        ->map(fn (LaravelRoute $r): string => $r->methods()[0].' '.$r->uri())
        ->reject(fn (string $s): bool => str_contains($s, 'storage/') || str_contains($s, 'up'))
        ->values()->all();

    expect($public)->toEqualCanonicalizing([
        'GET entrar', 'POST entrar',
        'GET olvide-mi-contrasena', 'POST olvide-mi-contrasena',
        'GET restablecer-contrasena/{token}', 'POST restablecer-contrasena',
        'GET reloj/activar', 'POST reloj/activar',
        'GET reloj', 'GET reloj/encabezado', 'GET reloj/hora', 'POST reloj/registrar',
    ]);
});
