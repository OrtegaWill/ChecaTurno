<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateDay;
use App\Models\AttendanceIncident;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\Holiday;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Models\VacationRequest;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'America/Mexico_City'));
});

/** Supervisor con un empleado a cargo (con horario lun-vie) y un empleado ajeno; el administrador autoriza al supervisor. */
function vacationWorld(): array
{
    $boss = Employee::factory()->create();
    $supervisor = User::factory()->supervisor()->create(['employee_id' => $boss->id]);
    $worker = Employee::factory()->create(['supervisor_id' => $boss->id]);
    $workerUser = User::factory()->employee()->create(['employee_id' => $worker->id]);
    $stranger = Employee::factory()->create(['supervisor_id' => Employee::factory()->create()->id]);
    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $d) {
        $schedule->days()->create(['iso_weekday' => $d, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    foreach ([$boss, $worker, $stranger] as $e) {
        EmployeeScheduleAssignment::create(['employee_id' => $e->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);
    }

    return compact('boss', 'supervisor', 'worker', 'workerUser', 'stranger');
}

function giveBalance(Employee $e, float $days, int $year = 2026): VacationBalance
{
    $b = VacationBalance::create(['employee_id' => $e->id, 'period_year' => $year, 'days_available' => $days]);
    VacationBalanceMovement::create(['employee_id' => $e->id, 'vacation_balance_id' => $b->id, 'movement_type' => 'ADMIN_CREDIT', 'days_delta' => $days, 'description' => 'Saldo inicial', 'created_by_user_id' => User::factory()->admin()->create()->id]);

    return $b;
}

function pendingVacation(Employee $e, string $start, string $end, float $days): VacationRequest
{
    return VacationRequest::create(['employee_id' => $e->id, 'start_date' => $start, 'end_date' => $end, 'requested_days' => $days, 'status' => 'PENDING', 'requested_at' => now()]);
}

it('CA-VAC-01 calcula los días solicitados y queda PENDING', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);
    signIn($w['workerUser']);

    $this->post(route('me.vacations.store'), ['start_date' => '2026-12-07', 'end_date' => '2026-12-09'])->assertSessionHasNoErrors();

    $request = VacationRequest::firstOrFail();
    expect((float) $request->requested_days)->toBe(3.0)->and($request->status->value)->toBe('PENDING');
});

it('CA-VAC-02 no cuenta fines de semana ni festivos', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 10);
    Holiday::create(['holiday_date' => '2026-12-08', 'name' => 'Festivo de prueba']);
    signIn($w['workerUser']);

    $this->post(route('me.vacations.store'), ['start_date' => '2026-12-07', 'end_date' => '2026-12-14']); // lun a lun

    expect((float) VacationRequest::firstOrFail()->requested_days)->toBe(5.0); // 7, 9, 10, 11 y 14
});

it('rechaza saldo insuficiente, fechas pasadas y rangos que cruzan de año al solicitar', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 2);
    signIn($w['workerUser']);

    $this->post(route('me.vacations.store'), ['start_date' => '2026-12-07', 'end_date' => '2026-12-09'])->assertSessionHasErrors('action');
    $this->post(route('me.vacations.store'), ['start_date' => '2026-11-02', 'end_date' => '2026-11-03'])->assertSessionHasErrors('action');
    $this->post(route('me.vacations.store'), ['start_date' => '2026-12-30', 'end_date' => '2027-01-04'])->assertSessionHasErrors('action');

    expect(VacationRequest::count())->toBe(0);
});

it('CA-VAC-07 un traslape con otra solicitud se rechaza al crear', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 10);
    pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['workerUser']);

    $this->post(route('me.vacations.store'), ['start_date' => '2026-12-09', 'end_date' => '2026-12-10'])->assertSessionHasErrors('action');

    expect(VacationRequest::count())->toBe(1);
});

it('CA-VAC-04 aprobar crea un solo VACATION_USE y un doble clic no descuenta dos veces', function () {
    $w = vacationWorld();
    $balance = giveBalance($w['worker'], 5);
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);

    $this->post(route('requests.vacations.approve', $request))->assertSessionHasNoErrors();
    $this->post(route('requests.vacations.approve', $request))->assertSessionHasErrors('action');

    expect(VacationBalanceMovement::where('movement_type', 'VACATION_USE')->count())->toBe(1)
        ->and((float) $balance->fresh()->days_available)->toBe(2.0)
        ->and($request->fresh()->status->value)->toBe('APPROVED');
});

it('RF-VAC-02 el saldo coincide con la suma de sus movimientos', function () {
    $w = vacationWorld();
    $balance = giveBalance($w['worker'], 5);
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);
    $this->post(route('requests.vacations.approve', $request));

    expect((float) $balance->fresh()->days_available)->toBe((float) VacationBalanceMovement::where('vacation_balance_id', $balance->id)->sum('days_delta'));
});

it('CA-VAC-03 con saldo insuficiente al aprobar se rechaza y el saldo no cambia', function () {
    $w = vacationWorld();
    $balance = giveBalance($w['worker'], 2);
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);

    $this->post(route('requests.vacations.approve', $request))->assertSessionHasErrors('action');

    expect((float) $balance->fresh()->days_available)->toBe(2.0)->and($request->fresh()->status->value)->toBe('PENDING');
});

it('CA-VAC-05 el supervisor no aprueba su propia solicitud, el administrador sí', function () {
    $w = vacationWorld();
    giveBalance($w['boss'], 5);
    $own = pendingVacation($w['boss'], '2026-12-07', '2026-12-09', 3);

    signIn($w['supervisor']);
    $this->post(route('requests.vacations.approve', $own))->assertForbidden();

    signIn(User::factory()->admin()->create());
    $this->post(route('requests.vacations.approve', $own))->assertSessionHasNoErrors();
    expect($own->fresh()->status->value)->toBe('APPROVED');
});

it('un supervisor no resuelve solicitudes de empleados de otro equipo', function () {
    $w = vacationWorld();
    giveBalance($w['stranger'], 5);
    $request = pendingVacation($w['stranger'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);

    $this->post(route('requests.vacations.approve', $request))->assertForbidden();
});

it('CA-PER-02 cada quien ve solo las solicitudes de su alcance', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);
    pendingVacation($w['worker'], '2026-12-07', '2026-12-07', 1);
    pendingVacation($w['stranger'], '2026-12-08', '2026-12-08', 1);

    signIn($w['supervisor']);
    $this->get(route('requests.index'))->assertOk()->assertSee($w['worker']->fullName())->assertDontSee($w['stranger']->fullName());

    signIn($w['workerUser']);
    $this->get(route('me.vacations.index'))->assertOk()->assertSee('07/12/2026')->assertDontSee('08/12/2026');
    $this->get(route('requests.index'))->assertForbidden();
});

it('CA-VAC-06 cancelar una vacación aprobada futura la revierte y devuelve el saldo', function () {
    $w = vacationWorld();
    $balance = giveBalance($w['worker'], 5);
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);
    $this->post(route('requests.vacations.approve', $request));

    $this->post(route('requests.vacations.cancel', $request))->assertSessionHasNoErrors();

    expect((float) $balance->fresh()->days_available)->toBe(5.0)
        ->and(VacationBalanceMovement::where('movement_type', 'REVERSAL')->count())->toBe(1)
        ->and($request->fresh()->status->value)->toBe('CANCELLED');
});

it('el empleado cancela una pendiente pero no una aprobada', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);
    $pending = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    $approved = pendingVacation($w['worker'], '2026-12-14', '2026-12-15', 2);
    $approved->update(['status' => 'APPROVED']);
    signIn($w['workerUser']);

    $this->post(route('me.vacations.cancel', $pending))->assertSessionHasNoErrors();
    $this->post(route('me.vacations.cancel', $approved))->assertSessionHasErrors('action');

    expect($pending->fresh()->status->value)->toBe('CANCELLED')->and($approved->fresh()->status->value)->toBe('APPROVED');
});

it('rechazar exige comentario', function () {
    $w = vacationWorld();
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-09', 3);
    signIn($w['supervisor']);

    $this->post(route('requests.vacations.reject', $request), ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post(route('requests.vacations.reject', $request), ['comment' => 'Cierre de inventario'])->assertSessionHasNoErrors();

    expect($request->fresh()->status->value)->toBe('REJECTED');
});

it('RF-VAC-07 aprobar vacaciones justifica las faltas ya generadas en esas fechas', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);
    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07'); // falta del lunes
    expect(AttendanceIncident::where('status', 'OPEN')->count())->toBe(1);

    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-07', 1);
    signIn($w['supervisor']);
    $this->post(route('requests.vacations.approve', $request));

    $incident = AttendanceIncident::firstOrFail();
    expect($incident->status->value)->toBe('JUSTIFIED')->and($incident->vacation_request_id)->toBe($request->id);
});

it('CA-ASI-03 con vacaciones aprobadas no se genera falta', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-07', 1);
    signIn($w['supervisor']);
    $this->post(route('requests.vacations.approve', $request));

    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07');

    expect(AttendanceIncident::count())->toBe(0);
});

it('RF-VAC-01 el administrador abona y carga con descripción, sin permitir saldo negativo', function () {
    $w = vacationWorld();
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.balances.adjust', $w['worker']), ['year' => 2026, 'kind' => 'credit', 'days' => 12, 'description' => 'Saldo por antigüedad'])->assertSessionHasNoErrors();
    $this->post(route('admin.balances.adjust', $w['worker']), ['year' => 2026, 'kind' => 'debit', 'days' => 20, 'description' => 'Exceso'])->assertSessionHasErrors('action');
    $this->post(route('admin.balances.adjust', $w['worker']), ['year' => 2026, 'kind' => 'debit', 'days' => 2, 'description' => ''])->assertSessionHasErrors('description');

    expect((float) VacationBalance::firstOrFail()->days_available)->toBe(12.0)->and(VacationBalanceMovement::count())->toBe(1);
});

it('solo el administrador ajusta saldos', function () {
    $w = vacationWorld();
    signIn($w['supervisor']);

    $this->post(route('admin.balances.adjust', $w['worker']), ['year' => 2026, 'kind' => 'credit', 'days' => 1, 'description' => 'x'])->assertForbidden();
});

it('los movimientos de saldo no se modifican ni se borran', function () {
    $w = vacationWorld();
    giveBalance($w['worker'], 5);

    expect(fn () => VacationBalanceMovement::firstOrFail()->update(['description' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => VacationBalanceMovement::firstOrFail()->delete())->toThrow(LogicException::class);
});

it('el calendario muestra a los ausentes aprobados del equipo', function () {
    $w = vacationWorld();
    $request = pendingVacation($w['worker'], '2026-12-07', '2026-12-08', 2);
    $request->update(['status' => 'APPROVED']);
    signIn($w['supervisor']);

    $this->get(route('vacation-calendar', ['mes' => '2026-12']))->assertOk()->assertSee($w['worker']->fullName());
});
