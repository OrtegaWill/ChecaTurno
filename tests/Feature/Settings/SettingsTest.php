<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\CompanyTime;
use App\Support\OpenShifts;
use App\Support\Settings;
use Database\Seeders\SystemSettingSeeder;

beforeEach(fn () => $this->seed(SystemSettingSeeder::class));

function settingsPayload(array $overrides = []): array
{
    return array_merge([
        'company_name' => 'Bella Qeen', 'company_location' => 'México', 'timezone' => 'America/Mexico_City',
        'meal_break_enabled' => 0, 'late_tolerance_default_minutes' => 10, 'min_minutes_between_punches' => 5,
        'max_open_shift_hours' => 16, 'nip_length' => 6, 'nip_max_failed_attempts' => 5, 'nip_lock_minutes' => 5,
        'activation_code_minutes' => 15, 'device_ip_restriction_enabled' => 0, 'device_allowed_ips' => '',
    ], $overrides);
}

it('los valores de fábrica son los de Bella Qeen', function () {
    expect(Settings::get('company_name'))->toBe('Bella Qeen')
        ->and(Settings::get('timezone'))->toBe('America/Mexico_City')
        ->and(Settings::mealBreakEnabled())->toBeFalse();
    authorizeThisBrowser();
    $this->get(route('clock.header'))->assertJson(['system' => 'ChecaTurno', 'company' => 'Bella Qeen']);
});

it('CA-CFG-01 el nombre y la ubicación editados se reflejan de inmediato en el reloj', function () {
    authorizeThisBrowser();
    $this->get(route('clock.show'))->assertSee('Bella Qeen');
    signIn(User::factory()->admin()->create());

    $this->put(route('admin.settings.update'), settingsPayload(['company_name' => 'Bella Qeen Spa', 'company_location' => 'Guadalajara, Jalisco']))
        ->assertSessionHasNoErrors();

    $this->get(route('clock.show'))->assertOk()->assertSee('Bella Qeen Spa')->assertSee('Guadalajara, Jalisco')->assertSee('ChecaTurno');
    $this->get(route('clock.header'))->assertJson(['company' => 'Bella Qeen Spa', 'location' => 'Guadalajara, Jalisco']);
});

it('RF-CFG-02 cada cambio queda en auditoría con valor anterior y nuevo, y sin cambios no se audita', function () {
    $admin = signIn(User::factory()->admin()->create());

    $this->put(route('admin.settings.update'), settingsPayload());
    expect(AuditLog::where('action', 'settings.updated')->count())->toBe(0);

    $this->put(route('admin.settings.update'), settingsPayload(['company_name' => 'Nueva', 'max_open_shift_hours' => 12]));
    $log = AuditLog::where('action', 'settings.updated')->firstOrFail();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->old_values)->toBe(['company_name' => 'Bella Qeen', 'max_open_shift_hours' => 16])
        ->and($log->new_values)->toBe(['company_name' => 'Nueva', 'max_open_shift_hours' => 12]);
});

it('valida rangos y la zona horaria', function (string $field, mixed $value) {
    signIn(User::factory()->admin()->create());

    $this->put(route('admin.settings.update'), settingsPayload([$field => $value]))->assertSessionHasErrors($field);
    expect(Settings::get('company_name'))->toBe('Bella Qeen');
})->with([
    ['company_name', 'A'], ['company_name', str_repeat('x', 81)], ['company_location', ''],
    ['timezone', 'Europe/Madrid'], ['late_tolerance_default_minutes', 61], ['min_minutes_between_punches', 0],
    ['max_open_shift_hours', 7], ['nip_length', 3], ['nip_length', 9], ['nip_max_failed_attempts', 2], ['nip_lock_minutes', 0],
]);

it('cambiar la zona horaria cambia la fecha laboral hacia adelante', function () {
    signIn(User::factory()->admin()->create());
    $this->put(route('admin.settings.update'), settingsPayload(['timezone' => 'America/Tijuana']));

    expect(CompanyTime::timezone())->toBe('America/Tijuana');
});

it('RF-CFG-03 no existe ningún ajuste de horas extra', function () {
    signIn(User::factory()->admin()->create());

    $this->get(route('admin.settings.edit'))->assertOk()->assertDontSee('extra', false);
    expect(SystemSetting::where('setting_key', 'like', '%overtime%')->orWhere('setting_key', 'like', '%extra%')->count())->toBe(0);
});

it('CA-CFG-02 no se activa el registro de comida con jornadas abiertas', function () {
    signIn(User::factory()->admin()->create());
    app()->instance(OpenShifts::class, new class extends OpenShifts
    {
        public function exist(): bool
        {
            return true;
        }
    });

    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 1, 'meal_break_confirm' => 1, 'meal_break_reason' => 'Nueva política']))
        ->assertSessionHasErrors('meal_break_enabled');
    expect(Settings::get('meal_break_pending'))->toBeNull();
});

it('§6.1 el registro de comida exige confirmación y motivo, y aplica desde las 00:00 del día siguiente', function () {
    signIn(User::factory()->admin()->create());

    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 1]))->assertSessionHasErrors('meal_break_enabled');
    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 1, 'meal_break_confirm' => 1]))->assertSessionHasErrors('meal_break_enabled');
    expect(Settings::mealBreakEnabled())->toBeFalse();

    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 1, 'meal_break_confirm' => 1, 'meal_break_reason' => 'Turno largo']))
        ->assertSessionHasNoErrors();

    expect(Settings::mealBreakEnabled())->toBeFalse(); // hoy sigue sin comida
    $tomorrow = CompanyTime::now()->addDay()->startOfDay();
    expect(Settings::get('meal_break_effective_from'))->toBe($tomorrow->toDateString());

    $this->travelTo($tomorrow->addMinute());
    expect(Settings::mealBreakEnabled())->toBeTrue();

    $log = AuditLog::where('action', 'settings.updated')->latest('id')->firstOrFail();
    expect($log->description)->toContain('Turno largo')->and($log->new_values['meal_break_enabled'])->toBeTrue();
});

it('un cambio programado puede revertirse sin perder el valor vigente', function () {
    signIn(User::factory()->admin()->create());
    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 1, 'meal_break_confirm' => 1, 'meal_break_reason' => 'Prueba']));
    $this->travelTo(CompanyTime::now()->addDays(2)); // ya vigente
    expect(Settings::mealBreakEnabled())->toBeTrue();

    $this->put(route('admin.settings.update'), settingsPayload(['meal_break_enabled' => 0, 'meal_break_confirm' => 1, 'meal_break_reason' => 'Revertir']));

    expect(Settings::mealBreakEnabled())->toBeTrue(); // hasta las 00:00 de mañana
    $this->travelTo(CompanyTime::now()->addDay());
    expect(Settings::mealBreakEnabled())->toBeFalse();
});

it('solo el administrador entra a la configuración', function () {
    foreach (['employee', 'supervisor'] as $role) {
        signIn(User::factory()->{$role}()->create());
        $this->get(route('admin.settings.edit'))->assertForbidden();
        $this->put(route('admin.settings.update'), settingsPayload(['company_name' => 'Hack']))->assertForbidden();
    }
    expect(Settings::get('company_name'))->toBe('Bella Qeen');
});
