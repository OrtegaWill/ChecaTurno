<?php

declare(strict_types=1);

use App\Actions\Devices\ReviewDevices;
use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\DashboardCards;
use App\Support\DeviceCredential;
use App\Support\DeviceNetwork;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->seed(SystemSettingSeeder::class));

it('SPEC-04 §5.2 la red habitual es el /24 de IPv4 o el /48 de IPv6', function () {
    expect(DeviceNetwork::of('192.168.1.77'))->toBe('192.168.1.0/24')
        ->and(DeviceNetwork::of('2001:db8:abcd:1234::1'))->toBe('2001:db8:abcd::/48')
        ->and(DeviceNetwork::of('no-es-ip'))->toBeNull();
});

it('SPEC-04 §5.2 marca el equipo cuando se usa desde otra red y no bloquea', function () {
    $device = authorizeThisBrowser();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get(route('clock.show'))->assertOk();
    expect($device->fresh()->usual_network)->toBe('10.0.0.0/24')->and($device->fresh()->ip_anomaly_at)->toBeNull();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->get(route('clock.show'))->assertOk();
    expect($device->fresh()->ip_anomaly_at)->toBeNull();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])->get(route('clock.show'))->assertOk();

    $device->refresh();
    expect($device->ip_anomaly_at)->not->toBeNull()->and($device->ip_anomaly_ip)->toBe('203.0.113.8')
        ->and(SecurityEvent::where('event_type', 'DEVICE_IP_ANOMALY')->count())->toBe(1);

    $admin = User::factory()->admin()->create();
    expect(DashboardCards::alerts($admin))->toContain('Equipos: 1 equipo(s) se usaron desde una red distinta a la habitual. Revísalos en Computadoras.');

    signIn($admin);
    $this->post(route('admin.devices.network', $device))->assertRedirect();
    $device->refresh();
    expect($device->ip_anomaly_at)->toBeNull()->and($device->usual_network)->toBe('203.0.113.0/24')
        ->and(AuditLog::where('action', 'device.network_confirmed')->exists())->toBeTrue();
});

it('SPEC-04 §5.5 el recordatorio mensual aparece a los 30 días y se apaga al registrar la revisión', function () {
    $admin = User::factory()->admin()->create();
    $device = authorizeThisBrowser();
    $device->update(['activated_at' => now()->subDays(10)]);
    expect(ReviewDevices::isDue())->toBeFalse();

    $device->update(['activated_at' => now()->subDays(31)]);
    expect(ReviewDevices::isDue())->toBeTrue()
        ->and(DashboardCards::alerts($admin))->toContain('Equipos: toca la revisión mensual de computadoras autorizadas.');

    signIn($admin);
    $this->post(route('admin.devices.review'))->assertRedirect();

    expect(ReviewDevices::isDue())->toBeFalse()->and(AuditLog::where('action', 'devices.reviewed')->exists())->toBeTrue();
    $this->travel(31)->days();
    expect(ReviewDevices::isDue())->toBeTrue();
});

it('CA-DEV-10 la ficha del equipo muestra cuántas checadas registró sin credenciales', function () {
    $device = authorizeThisBrowser();
    signIn(User::factory()->admin()->create());

    $html = $this->get(route('admin.devices.show', $device))->assertOk()->assertSee('Checadas registradas')->getContent();

    expect($html)->not->toContain($device->device_uuid)->and(DeviceCredential::COOKIE)->toBeString();
});

it('RN-TIE-01 una desviación de más de 60 s registra CLOCK_DRIFT y alerta en el dashboard', function () {
    Http::fake(['*' => Http::response('', 200, ['Date' => now()->addMinutes(5)->toRfc7231String()])]);

    $this->artisan('clock:check-drift')->assertFailed();

    expect(SecurityEvent::where('event_type', 'CLOCK_DRIFT')->count())->toBe(1)
        ->and(DashboardCards::alerts(User::factory()->admin()->create()))->toContain('La hora del servidor se desvió más de 60 s de la referencia. Revisa el reloj del servidor (RN-TIE-01).');
});

it('RN-TIE-01 sin desviación no registra nada y sin red se omite', function () {
    Http::fake(['*' => Http::response('', 200, ['Date' => now()->toRfc7231String()])]);
    $this->artisan('clock:check-drift')->assertSuccessful();
    expect(SecurityEvent::where('event_type', 'CLOCK_DRIFT')->count())->toBe(0);

    Http::fake(fn () => throw new ConnectionException('sin salida'));
    $this->artisan('clock:check-drift')->assertSuccessful();
});
