<?php

declare(strict_types=1);

use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\SecurityEvent;
use App\Models\WorkSchedule;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    RateLimiter::clear('punch-fail:ip:127.0.0.1');
});

/** Lunes 09:00–18:00, tolerancia 10 min, vigente desde enero (hora local = UTC-6). */
function workEmployee(array $overrides = []): Employee
{
    $employee = Employee::factory()->create(array_merge(['nip_hash' => Hash::make('581937'), 'nip_must_change' => false], $overrides));
    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $day) {
        $schedule->days()->create(['iso_weekday' => $day, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    EmployeeScheduleAssignment::create(['employee_id' => $employee->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);

    return $employee;
}

/** postJson no envía las cookies sin cifrar del equipo en las pruebas; se usa post con Accept JSON. */
function jsonPost(array $data)
{
    return test()->withHeaders(['Accept' => 'application/json'])->post(route('clock.punch'), $data);
}

function punch(Employee $employee, string $event = 'ENTRY', array $extra = [])
{
    return jsonPost(array_merge([
        'employee_code' => $employee->employee_code, 'nip' => '581937', 'event' => $event, 'request_id' => (string) Str::uuid(),
    ], $extra));
}

/** Lunes 7 de diciembre de 2026, hora local de México. */
function at(string $local): void
{
    test()->travelTo(CarbonImmutable::parse('2026-12-07 '.$local, 'America/Mexico_City'));
}

it('CA-CHK-01 y CA-DEV-10 crea una ENTRY con la hora del servidor ligada al equipo', function () {
    $device = authorizeThisBrowser();
    $employee = workEmployee();
    at('08:55:00');

    punch($employee)->assertOk()->assertJson(['status' => 'ok', 'late' => false]);

    $record = AttendanceRecord::firstOrFail();
    expect($record->event_type->value)->toBe('ENTRY')
        ->and($record->device_id)->toBe($device->id)
        ->and($record->source)->toBe('KIOSK')
        ->and($record->local_work_date->toDateString())->toBe('2026-12-07')
        ->and($record->recorded_at->format('H:i'))->toBe('14:55')
        ->and($record->sequence_no)->toBe(1);
});

it('CA-CHK-13 y CA-CHK-05 ignora cualquier hora enviada por el navegador', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('09:00:00');

    punch($employee, 'ENTRY', ['recorded_at' => '2020-01-01 03:00:00', 'time' => '03:00', 'local_work_date' => '2020-01-01'])->assertOk();

    expect(AttendanceRecord::first()->recorded_at->format('Y-m-d H:i'))->toBe('2026-12-07 15:00');
});

it('CA-CHK-02 y RF-CHK-07 registra la salida y muestra el primer nombre con la hora local', function () {
    authorizeThisBrowser();
    $employee = workEmployee(['first_name' => 'Ana María']);
    at('09:00:00');
    punch($employee)->assertOk();
    at('18:02:00');

    punch($employee, 'EXIT')->assertOk()->assertJson(['message' => 'Ana · Salida registrada 18:02']);
    expect(AttendanceRecord::pluck('event_type')->map->value->all())->toBe(['ENTRY', 'EXIT']);
});

it('CA-CHK-03 y CA-CHK-04 no registra entrada doble ni salida sin entrada y explica por qué', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('09:00:00');

    punch($employee, 'EXIT')->assertStatus(422)->assertJson(['message' => 'No tienes entrada registrada.']);
    punch($employee)->assertOk();
    at('09:30:00');
    punch($employee)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Ya registraste tu entrada a las 09:00'));

    expect(AttendanceRecord::count())->toBe(1);
});

it('RN-ASI-04 pide esperar entre dos checadas seguidas', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('09:00:00');
    punch($employee)->assertOk();
    at('09:02:00');

    punch($employee, 'EXIT')->assertStatus(422)->assertJson(['message' => 'Espera un momento antes de volver a checar.']);
});

it('RF-CHK-08 avisa el retardo de la primera entrada y CA-ASI-01 respeta la tolerancia al minuto', function () {
    authorizeThisBrowser();
    $onTime = workEmployee();
    $late = workEmployee();
    at('09:10:59');
    punch($onTime)->assertOk()->assertJson(['late' => false]);
    at('09:11:00');

    punch($late)->assertOk()->assertJson(['late' => true])->assertJsonPath('message', fn ($m) => str_ends_with($m, '09:11 (retardo)'));
});

it('CA-CHK-06 un equipo no autorizado o revocado no registra nada', function () {
    $employee = workEmployee();

    punch($employee)->assertForbidden();
    expect(AttendanceRecord::count())->toBe(0);

    $device = authorizeThisBrowser();
    $device->update(['status' => DeviceStatus::Revoked]);
    punch($employee)->assertForbidden();
    expect(AttendanceRecord::count())->toBe(0);
});

it('CA-CHK-08 y RF-CHK-11 reenviar el mismo request_id no duplica y devuelve el resultado original', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('09:00:00');
    $requestId = (string) Str::uuid();

    $first = punch($employee, 'ENTRY', ['request_id' => $requestId])->assertOk()->json('message');
    $second = punch($employee, 'ENTRY', ['request_id' => $requestId])->assertOk()->json('message');

    expect($second)->toBe($first)->and(AttendanceRecord::count())->toBe(1);
});

it('CA-CHK-07 dos entradas del mismo empleado desde dos equipos dejan una sola ENTRY', function () {
    $employee = workEmployee();
    at('09:00:00');

    authorizeThisBrowser('Recepción');
    punch($employee)->assertOk();
    authorizeThisBrowser('Bodega');
    punch($employee)->assertStatus(422);

    expect(AttendanceRecord::where('event_type', 'ENTRY')->count())->toBe(1);
});

it('RF-CHK-09 y RNF-CHK-02 el error de credenciales es el mismo para empleado inexistente y NIP malo', function () {
    authorizeThisBrowser();
    $employee = workEmployee();

    $wrongNip = punch($employee, 'ENTRY', ['nip' => '000111'])->assertStatus(422)->json('message');
    $missing = punch($employee, 'ENTRY', ['employee_code' => 'NO-EXISTE'])->assertStatus(422)->json('message');

    expect($missing)->toBe($wrongNip)->and(AttendanceRecord::count())->toBe(0);
});

it('CA-CHK-09 cinco NIP erróneos bloquean y el sexto intento, aun correcto, se rechaza', function () {
    authorizeThisBrowser();
    $employee = workEmployee();

    foreach (range(1, 5) as $i) {
        punch($employee, 'ENTRY', ['nip' => '000111'])->assertStatus(422);
    }
    punch($employee)->assertStatus(422);

    expect(AttendanceRecord::count())->toBe(0)
        ->and($employee->fresh()->nip_locked_until)->not->toBeNull()
        ->and(SecurityEvent::where('event_type', 'NIP_LOCKED')->exists())->toBeTrue();

    $this->travel(6)->minutes();
    punch($employee)->assertOk();
});

it('RNF-CHK-01 los empleados inexistentes cuentan contra el equipo: 10 fallos y se limita', function () {
    authorizeThisBrowser();

    foreach (range(1, 10) as $i) {
        jsonPost(['employee_code' => 'X'.$i, 'nip' => '123456', 'event' => 'ENTRY', 'request_id' => (string) Str::uuid()])->assertStatus(422);
    }
    jsonPost(['employee_code' => 'X99', 'nip' => '123456', 'event' => 'ENTRY', 'request_id' => (string) Str::uuid()])->assertStatus(429);
});

it('CA-CHK-12 un empleado dado de baja no checa y recibe el mensaje genérico', function () {
    authorizeThisBrowser();
    $employee = workEmployee(['status' => EmployeeStatus::Terminated, 'termination_date' => '2026-06-30']);

    punch($employee)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Número de empleado o NIP incorrecto'));
});

it('RF-CHK-13 con NIP por cambiar pide uno nuevo y registra con él', function () {
    authorizeThisBrowser();
    $employee = workEmployee(['nip_must_change' => true]);
    at('09:00:00');

    punch($employee)->assertStatus(409)->assertJson(['reason' => 'nip_change_required']);
    expect(AttendanceRecord::count())->toBe(0);

    punch($employee, 'ENTRY', ['new_nip' => '123456', 'new_nip_confirmation' => '123456'])->assertStatus(422)->assertJson(['reason' => 'nip_invalid']);
    punch($employee, 'ENTRY', ['new_nip' => '482915', 'new_nip_confirmation' => '482916'])->assertStatus(422);
    punch($employee, 'ENTRY', ['new_nip' => '482915', 'new_nip_confirmation' => '482915'])->assertOk();

    $employee->refresh();
    expect($employee->nip_must_change)->toBeFalse()->and(Hash::check('482915', $employee->nip_hash))->toBeTrue();
    $log = AuditLog::where('action', 'employee.nip_changed')->firstOrFail();
    expect(json_encode($log->toArray()))->not->toContain('482915');
});

it('CA-ASI-11 una checada no se puede modificar ni borrar desde la aplicación', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('09:00:00');
    punch($employee)->assertOk();
    $record = AttendanceRecord::firstOrFail();

    expect(fn () => $record->update(['event_type' => 'EXIT']))->toThrow(LogicException::class)
        ->and(fn () => $record->delete())->toThrow(LogicException::class);
});

it('RN-ASI-02 y CA-ASI-05 la salida de un turno nocturno hereda la fecha laboral de la entrada', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('22:00:00');
    punch($employee)->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 06:00:00', 'America/Mexico_City'));

    punch($employee, 'EXIT')->assertOk();

    expect(AttendanceRecord::pluck('local_work_date')->map->toDateString()->unique()->all())->toBe(['2026-12-07']);
});

it('RN-ASI-05 tras la jornada abierta máxima solo se acepta una entrada nueva', function () {
    authorizeThisBrowser();
    $employee = workEmployee();
    at('06:00:00');
    punch($employee)->assertOk();
    $this->travel(17)->hours();

    punch($employee, 'EXIT')->assertStatus(422);
    punch($employee)->assertOk();
    expect(AttendanceRecord::where('event_type', 'ENTRY')->count())->toBe(2);
});

it('RF-CHK-02 la hora del reloj viene del servidor', function () {
    authorizeThisBrowser();
    at('10:24:36');

    $this->withHeaders(['Accept' => 'application/json'])->get(route('clock.time'))->assertOk()
        ->assertJson(['utc' => '2026-12-07T16:24:36.000Z', 'timezone' => 'America/Mexico_City', 'iso_week' => 50])
        ->assertHeader('Cache-Control');
});

it('RF-CHK-01 la pantalla del reloj muestra el formulario sin identificadores ni credenciales', function () {
    $device = authorizeThisBrowser();

    $html = $this->get(route('clock.show'))->assertOk()->assertSee('Registrar entrada')->assertSee('Registrar salida')->getContent();

    expect($html)->not->toContain($device->device_uuid)->and($html)->not->toContain((string) $device->token_hash);
});

it('RF-CHK-04 y RNF-CHK-03 el NIP no queda en el registro de seguridad ni en la respuesta', function () {
    authorizeThisBrowser();
    $employee = workEmployee();

    $response = punch($employee, 'ENTRY', ['nip' => '777123'])->assertStatus(422);

    expect($response->getContent())->not->toContain('777123');
    foreach (SecurityEvent::all() as $event) {
        expect(json_encode($event->toArray()))->not->toContain('777123');
    }
});

it('RF-CHK-17 el cierre reconoce el modo de comida de la configuración en el formulario', function () {
    authorizeThisBrowser();
    Settings::set('meal_break_enabled', true);

    $this->get(route('clock.show'))->assertSee('Salida a comida')->assertSee('Regreso de comida');
});

it('con comida activada se permite la salida directa si no se registró la comida', function () {
    authorizeThisBrowser();
    Settings::set('meal_break_enabled', true);
    $employee = workEmployee();

    at('09:00:00');
    punch($employee, 'ENTRY')->assertOk();
    at('13:00:00');
    punch($employee, 'EXIT')->assertOk();

    expect(AttendanceRecord::pluck('event_type')->map->value->all())->toBe(['ENTRY', 'EXIT']);
});

it('con comida activada la secuencia con comida sigue vigente y no se puede regresar sin salir', function () {
    authorizeThisBrowser();
    Settings::set('meal_break_enabled', true);
    $employee = workEmployee();

    at('09:00:00');
    punch($employee, 'ENTRY')->assertOk();
    at('13:00:00');
    punch($employee, 'MEAL_START')->assertOk();
    at('13:30:00');
    punch($employee, 'EXIT')->assertStatus(422); // salió a comer: falta el regreso
    punch($employee, 'MEAL_END')->assertOk();
    at('18:00:00');
    punch($employee, 'EXIT')->assertOk();
});
