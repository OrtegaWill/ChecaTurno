<?php

declare(strict_types=1);

use App\Enums\DeviceStatus;
use App\Models\AuditLog;
use App\Models\AuthorizedDevice;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\DashboardCards;
use App\Support\DeviceCredential;
use App\Support\Settings;
use Database\Seeders\SystemSettingSeeder;

beforeEach(fn () => $this->seed(SystemSettingSeeder::class));

/** Crea un equipo como administrador y devuelve el código en claro (se lee de la sesión flash). */
function createDeviceAs(User $admin, string $name = 'Recepción'): array
{
    test()->actingAs($admin)->withSession(['auth_role_id' => $admin->role_id]);
    $response = test()->post(route('admin.devices.store'), ['name' => $name]);
    $code = session('activation.code');

    return [AuthorizedDevice::where('name', $name)->firstOrFail(), $code, $response];
}

function activateWith(string $code)
{
    return test()->post(route('clock.activate.store'), ['code' => $code]);
}

function cookieFrom($response): ?string
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === DeviceCredential::COOKIE) {
            return $cookie->getValue();
        }
    }

    return null;
}

it('CA-DEV-02 sin cookie o con una inventada, el reloj responde Equipo no autorizado y registra el evento', function () {
    $this->get(route('clock.show'))->assertForbidden()->assertSee('Equipo no autorizado');
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, 'inventada')->getJson(route('clock.header'))->assertForbidden();

    expect(SecurityEvent::where('event_type', 'UNAUTHORIZED_DEVICE')->count())->toBe(2);
});

it('RF-DEV-02 y RF-DEV-03 el administrador genera un código y la PC lo canjea sin iniciar sesión', function () {
    [$device, $code] = createDeviceAs(User::factory()->admin()->create());

    expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/')
        ->and($device->status)->toBe(DeviceStatus::Pending);

    auth()->logout();
    $response = activateWith(strtolower($code));
    $response->assertRedirect(route('clock.show'));
    $token = cookieFrom($response);

    expect($token)->not->toBeNull()
        ->and($device->fresh()->status)->toBe(DeviceStatus::Active)
        ->and($device->fresh()->token_hash)->toBe(DeviceCredential::hash($token));
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $token)->get(route('clock.show'))->assertOk();
});

it('CA-DEV-08 la cookie es __Host-, HttpOnly, Secure, SameSite=Strict, Path=/ y sin Domain', function () {
    [, $code] = createDeviceAs(User::factory()->admin()->create());
    $cookie = collect(activateWith($code)->headers->getCookies())->first(fn ($c) => $c->getName() === '__Host-ct_device');

    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')->and($cookie->getPath())->toBe('/')->and($cookie->getDomain())->toBeNull();
});

it('RF-DEV-04 y CA-DEV-01 dos PC activas operan al mismo tiempo', function () {
    $admin = User::factory()->admin()->create();
    [, $codeA] = createDeviceAs($admin, 'Recepción');
    [, $codeB] = createDeviceAs($admin, 'Bodega');
    $tokenA = cookieFrom(activateWith($codeA));
    $tokenB = cookieFrom(activateWith($codeB));

    expect($tokenA)->not->toBe($tokenB);
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $tokenA)->get(route('clock.show'))->assertOk();
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $tokenB)->get(route('clock.show'))->assertOk();
});

it('CA-DEV-06 un código usado, caducado o inventado no activa; 5 fallos bloquean', function () {
    $admin = User::factory()->admin()->create();
    [$device, $code] = createDeviceAs($admin);
    activateWith($code)->assertRedirect();

    activateWith($code)->assertSessionHasErrors('code'); // ya usado
    expect(SecurityEvent::where('event_type', 'ACTIVATION_FAILED')->count())->toBe(1);

    foreach (range(1, 4) as $i) {
        activateWith('ZZZZ-ZZZ'.$i)->assertSessionHasErrors('code');
    }
    [, $fresh] = createDeviceAs($admin, 'Otra');
    activateWith($fresh)->assertSessionHasErrors('code'); // bloqueada la IP aunque el código sea válido
    expect(AuthorizedDevice::where('name', 'Otra')->first()->status)->toBe(DeviceStatus::Pending);
});

it('un código caducado no activa', function () {
    [$device, $code] = createDeviceAs(User::factory()->admin()->create());
    $this->travel(16)->minutes();

    activateWith($code)->assertSessionHasErrors('code');
    expect($device->fresh()->status)->toBe(DeviceStatus::Pending);
});

it('RF-DEV-02 la BD guarda solo el hash del código y la auditoría no contiene credenciales', function () {
    [$device, $code] = createDeviceAs(User::factory()->admin()->create());
    $token = cookieFrom(activateWith($code));

    $stored = json_encode(['codes' => $device->activationCodes()->get()->makeVisible('code_hash')->toArray(), 'audit' => AuditLog::all()->toArray(), 'events' => SecurityEvent::all()->toArray()]);
    expect($stored)->not->toContain(str_replace('-', '', $code))->and($stored)->not->toContain($token)
        ->and($stored)->not->toContain($device->device_uuid);
});

it('CA-DEV-03 revocar rechaza la siguiente solicitud y registra REVOKED_DEVICE_USED', function () {
    $admin = User::factory()->admin()->create();
    [$device, $code] = createDeviceAs($admin);
    $token = cookieFrom(activateWith($code));
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $token)->get(route('clock.show'))->assertOk();

    signIn($admin);
    $this->post(route('admin.devices.revoke', $device), ['reason' => 'Equipo extraviado'])->assertSessionHasNoErrors();
    expect($device->fresh()->status)->toBe(DeviceStatus::Revoked)->and($device->fresh()->revocation_reason)->toBe('Equipo extraviado');

    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $token)->get(route('clock.header'))->assertForbidden();
    expect(SecurityEvent::where('event_type', 'REVOKED_DEVICE_USED')->where('device_id', $device->id)->count())->toBe(1);
});

it('revocar exige motivo', function () {
    $admin = User::factory()->admin()->create();
    [$device] = createDeviceAs($admin);
    $this->post(route('admin.devices.revoke', $device), ['reason' => ''])->assertSessionHasErrors('reason');
    expect($device->fresh()->status)->toBe(DeviceStatus::Pending);
});

it('CA-DEV-09 un equipo desactivado no checa y al reactivarse vuelve sin repetir la activación', function () {
    $admin = User::factory()->admin()->create();
    [$device, $code] = createDeviceAs($admin);
    $token = cookieFrom(activateWith($code));

    signIn($admin);
    $this->post(route('admin.devices.disable', $device));
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $token)->get(route('clock.show'))->assertForbidden();

    $this->post(route('admin.devices.enable', $device));
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $token)->get(route('clock.show'))->assertOk();
});

it('CA-DEV-07 reautorizar emite un token nuevo y el anterior sigue siendo inválido', function () {
    $admin = User::factory()->admin()->create();
    [$device, $code] = createDeviceAs($admin);
    $old = cookieFrom(activateWith($code));

    signIn($admin);
    $this->post(route('admin.devices.revoke', $device), ['reason' => 'Prueba']);
    $this->post(route('admin.devices.code', $device));
    $new = cookieFrom(activateWith(session('activation.code')));

    expect($new)->not->toBe($old)->and($device->fresh()->status)->toBe(DeviceStatus::Active)->and($device->fresh()->revoked_at)->toBeNull();
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $old)->get(route('clock.show'))->assertForbidden();
    $this->withUnencryptedCookie(DeviceCredential::COOKIE, $new)->get(route('clock.show'))->assertOk();
});

it('un código nuevo invalida el anterior sin usar', function () {
    $admin = User::factory()->admin()->create();
    [$device, $first] = createDeviceAs($admin);
    $this->post(route('admin.devices.code', $device));
    $second = session('activation.code');

    activateWith($first)->assertSessionHasErrors('code');
    activateWith($second)->assertRedirect();
});

it('CA-DEV-04 y CA-DEV-05 la lista muestra los estados y nunca expone UUID, hash ni el código previo', function () {
    $admin = User::factory()->admin()->create();
    [$device, $code] = createDeviceAs($admin);
    $token = cookieFrom(activateWith($code));
    createDeviceAs($admin, 'Bodega');
    $device = $device->fresh();

    $html = $this->get(route('admin.devices.index'))->assertOk()->assertSee('Recepción')->assertSee('Activa')->assertSee('Pendiente de activar')->getContent();
    $detail = $this->get(route('admin.devices.show', $device))->assertOk()->getContent();

    foreach ([$html, $detail] as $page) {
        expect($page)->not->toContain($device->device_uuid)->and($page)->not->toContain($device->token_hash)
            ->and($page)->not->toContain($token)->and($page)->not->toContain(str_replace('-', '', $code));
    }
});

it('RF-DEV-01 solo devices.manage administra equipos', function () {
    signIn(User::factory()->supervisor()->create());
    $this->get(route('admin.devices.index'))->assertForbidden();
    $this->post(route('admin.devices.store'), ['name' => 'X'])->assertForbidden();
    expect(AuthorizedDevice::count())->toBe(0);
});

it('RNF-DEV-03 la cookie del dispositivo no depende de APP_KEY', function () {
    $device = authorizeThisBrowser();
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    $this->get(route('clock.show'))->assertOk();
    expect($device->fresh()->last_used_at)->not->toBeNull();
});

it('RNF-DEV-06 la restricción por IP rechaza equipos fuera de la lista', function () {
    authorizeThisBrowser();
    Settings::set('device_ip_restriction_enabled', true);
    Settings::set('device_allowed_ips', ['10.0.0.0/24']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get(route('clock.show'))->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->get(route('clock.show'))->assertOk();
});

it('RF-DEV-10 cinco rechazos en una hora generan alerta y el panel cuenta equipos activos', function () {
    $admin = User::factory()->admin()->create();
    authorizeThisBrowser();
    expect(collect(DashboardCards::cards())->firstWhere('key', 'active_devices')['value'])->toBe(1)
        ->and(DashboardCards::alerts($admin))->toBe([]);

    foreach (range(1, 5) as $i) {
        SecurityEvent::create(['event_type' => 'UNAUTHORIZED_DEVICE', 'ip_address' => '203.0.113.9']);
    }
    expect(DashboardCards::alerts($admin)[0])->toContain('5 intentos rechazados');
});

it('las computadoras nunca se eliminan', function () {
    [$device] = createDeviceAs(User::factory()->admin()->create());
    expect(fn () => $device->delete())->toThrow(LogicException::class);
});
