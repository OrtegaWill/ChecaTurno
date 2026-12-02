<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\User;
use App\Models\WorkSchedule;

function schedulePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Matutino', 'late_tolerance_minutes' => 10, 'is_active' => 1,
        'days' => [
            1 => ['work' => 1, 'start' => '09:00', 'end' => '17:00'],
            2 => ['work' => 1, 'start' => '09:00', 'end' => '17:00'],
            3 => ['start' => '', 'end' => ''],
            6 => ['work' => 1, 'start' => '22:00', 'end' => '06:00'],
        ],
    ], $overrides);
}

function makeSchedule(string $name = 'Matutino'): WorkSchedule
{
    $schedule = WorkSchedule::create(['name' => $name, 'late_tolerance_minutes' => 10]);
    $schedule->days()->create(['iso_weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);

    return $schedule;
}

it('RF-HOR-01 crea un horario con sus días y deja los demás como descanso', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.schedules.store'), schedulePayload())->assertSessionHasNoErrors()->assertRedirect(route('admin.schedules.index'));

    $schedule = WorkSchedule::with('days')->firstOrFail();
    expect($schedule->days->pluck('iso_weekday')->all())->toBe([1, 2, 6])
        ->and($schedule->weeklyHours())->toBe(8.0 + 8.0 + 8.0);
    expect(AuditLog::where('action', 'schedule.created')->exists())->toBeTrue();
});

it('RF-HOR-02 una salida menor que la entrada termina al día siguiente', function () {
    signIn(User::factory()->admin()->create());
    $this->post(route('admin.schedules.store'), schedulePayload());

    $night = WorkSchedule::firstOrFail()->days->firstWhere('iso_weekday', 6);
    expect($night->endsNextDay())->toBeTrue()->and($night->durationMinutes())->toBe(480);
    $this->get(route('admin.schedules.index'))->assertSee('sig. día');
});

it('valida días, horas y tolerancia', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.schedules.store'), schedulePayload(['days' => []]))->assertSessionHasErrors('days');
    $this->post(route('admin.schedules.store'), schedulePayload(['days' => [1 => ['work' => 1, 'start' => '09:00', 'end' => '09:00']]]))->assertSessionHasErrors('days.1.end');
    $this->post(route('admin.schedules.store'), schedulePayload(['days' => [1 => ['work' => 1, 'start' => '09:00', 'end' => '']]]))->assertSessionHasErrors('days.1.start');
    $this->post(route('admin.schedules.store'), schedulePayload(['late_tolerance_minutes' => 90]))->assertSessionHasErrors('late_tolerance_minutes');
    expect(WorkSchedule::count())->toBe(0);
});

it('RN-HOR-01 avisa, sin bloquear, cuando la jornada semanal pasa de 48 horas', function () {
    signIn(User::factory()->admin()->create());
    $days = collect(range(1, 6))->mapWithKeys(fn ($d) => [$d => ['work' => 1, 'start' => '08:00', 'end' => '17:00']])->all(); // 54 h

    $this->post(route('admin.schedules.store'), schedulePayload(['days' => $days]))->assertSessionHas('status', fn ($s) => str_contains($s, 'Aviso'));
    expect(WorkSchedule::count())->toBe(1);
});

it('CA-EMP-03 una asignación que se traslapa con otra se rechaza', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $a = makeSchedule('A');
    $b = makeSchedule('B');
    $url = route('admin.assignments.store', $employee);

    $this->post($url, ['schedule_id' => $a->id, 'effective_from' => '2026-01-01', 'effective_to' => '2026-06-30'])->assertSessionHasNoErrors();
    $this->post($url, ['schedule_id' => $b->id, 'effective_from' => '2026-06-30'])->assertSessionHasErrors('effective_from'); // toca el último día
    $this->post($url, ['schedule_id' => $b->id, 'effective_from' => '2025-12-01', 'effective_to' => '2026-01-01'])->assertSessionHasErrors('effective_from');
    $this->post($url, ['schedule_id' => $b->id, 'effective_from' => '2026-07-01'])->assertSessionHasNoErrors(); // contigua, sin fin
    $this->post($url, ['schedule_id' => $a->id, 'effective_from' => '2027-01-01'])->assertSessionHasErrors('effective_from'); // la abierta lo cubre

    expect(EmployeeScheduleAssignment::count())->toBe(2);
});

it('RF-HOR-03 cambiar de horario es cerrar la vigente y crear otra; consulta por fecha', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $a = makeSchedule('A');
    $b = makeSchedule('B');

    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => $a->id, 'effective_from' => '2026-01-01']);
    $assignment = EmployeeScheduleAssignment::firstOrFail();

    $this->put(route('admin.assignments.close', [$employee, $assignment]), ['effective_to' => '2026-03-31'])->assertSessionHasNoErrors();
    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => $b->id, 'effective_from' => '2026-04-01'])->assertSessionHasNoErrors();

    expect($employee->scheduleOn('2026-02-10')->schedule->name)->toBe('A')
        ->and($employee->scheduleOn('2026-04-01')->schedule->name)->toBe('B')
        ->and($employee->scheduleOn('2025-12-31'))->toBeNull();
    expect(AuditLog::whereIn('action', ['schedule.assigned', 'schedule.assignment_closed'])->count())->toBe(3);
});

it('no se asigna un horario inactivo ni se cierra antes de su inicio', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $inactive = makeSchedule('Viejo');
    $inactive->update(['is_active' => false]);
    $active = makeSchedule('Nuevo');

    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => $inactive->id, 'effective_from' => '2026-01-01'])->assertSessionHasErrors('schedule_id');

    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => $active->id, 'effective_from' => '2026-05-01']);
    $this->put(route('admin.assignments.close', [$employee, EmployeeScheduleAssignment::firstOrFail()]), ['effective_to' => '2026-04-01'])->assertSessionHasErrors('effective_to');
});

it('RF-HOR-05 un horario ya usado no cambia sus reglas: se duplica', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $schedule = makeSchedule();
    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);

    $payload = schedulePayload(['name' => 'Matutino', 'days' => [1 => ['work' => 1, 'start' => '10:00', 'end' => '18:00']]]);
    $this->put(route('admin.schedules.update', $schedule), $payload)->assertSessionHasErrors('name');
    expect($schedule->days()->first()->startHm())->toBe('09:00');

    // Renombrar sin tocar reglas sí se permite.
    $same = schedulePayload(['name' => 'Matutino L-V', 'late_tolerance_minutes' => 10, 'days' => [1 => ['work' => 1, 'start' => '09:00', 'end' => '17:00']]]);
    $this->put(route('admin.schedules.update', $schedule), $same)->assertSessionHasNoErrors();
    expect($schedule->fresh()->name)->toBe('Matutino L-V');

    $this->post(route('admin.schedules.duplicate', $schedule))->assertRedirect();
    $copy = WorkSchedule::where('name', 'like', '%copia%')->firstOrFail();
    expect($copy->days)->toHaveCount(1)->and($copy->hasHistory('2026-12-31'))->toBeFalse();
    $this->put(route('admin.schedules.update', $copy), $payload + ['name' => $copy->name])->assertSessionHasNoErrors();
});

it('la baja del empleado cierra su horario vigente', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $this->post(route('admin.assignments.store', $employee), ['schedule_id' => makeSchedule()->id, 'effective_from' => '2026-01-01']);

    $this->put(route('admin.employees.update', $employee), employeePayload(['employee_code' => $employee->employee_code, 'status' => 'TERMINATED', 'termination_date' => '2026-08-15']));

    expect(EmployeeScheduleAssignment::firstOrFail()->effective_to->toDateString())->toBe('2026-08-15');
});

it('solo el administrador gestiona horarios', function () {
    $employee = Employee::factory()->create();
    foreach (['employee', 'supervisor'] as $role) {
        signIn(User::factory()->{$role}()->create());
        $this->get(route('admin.schedules.index'))->assertForbidden();
        $this->post(route('admin.schedules.store'), schedulePayload())->assertForbidden();
        $this->post(route('admin.assignments.store', $employee), [])->assertForbidden();
    }
});
