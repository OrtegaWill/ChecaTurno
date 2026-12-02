<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateDay;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Models\VacationRequest;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00:00', 'America/Mexico_City'));
});

function permissionWorld(): array
{
    $boss = Employee::factory()->create();
    $supervisor = User::factory()->supervisor()->create(['employee_id' => $boss->id]);
    $worker = Employee::factory()->create(['supervisor_id' => $boss->id]);
    $workerUser = User::factory()->employee()->create(['employee_id' => $worker->id]);
    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $d) {
        $schedule->days()->create(['iso_weekday' => $d, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    EmployeeScheduleAssignment::create(['employee_id' => $worker->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);

    return compact('supervisor', 'worker', 'workerUser');
}

function localToUtc(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'America/Mexico_City')->utc();
}

function permission(Employee $e, string $from, string $to, string $status = 'PENDING', string $type = 'PERSONAL'): PermissionRequest
{
    return PermissionRequest::create(['employee_id' => $e->id, 'permission_type' => $type, 'start_at' => localToUtc($from), 'end_at' => localToUtc($to), 'reason' => 'Trámite', 'status' => $status, 'requested_at' => now()]);
}

function lateEntry(Employee $e, string $local = '2026-12-07 10:30:00'): void
{
    AttendanceRecord::create(['employee_id' => $e->id, 'event_type' => 'ENTRY', 'sequence_no' => 1, 'local_work_date' => '2026-12-07', 'recorded_at' => localToUtc($local), 'timezone' => 'America/Mexico_City']);
}

it('RF-PER-01 el empleado solicita con tipo, rango y motivo; las horas locales se guardan en UTC', function () {
    $w = permissionWorld();
    signIn($w['workerUser']);

    $this->post(route('me.permissions.store'), ['permission_type' => 'MEDICAL', 'start_at' => '2026-12-08T10:00', 'end_at' => '2026-12-08T12:00', 'reason' => 'Cita médica'])->assertSessionHasNoErrors();

    $p = PermissionRequest::firstOrFail();
    expect($p->start_at->format('H:i'))->toBe('16:00')->and($p->permission_type->value)->toBe('MEDICAL')->and($p->status->value)->toBe('PENDING');
});

it('RF-PER-01/02 exige motivo y un rango no inverso', function () {
    $w = permissionWorld();
    signIn($w['workerUser']);

    $this->post(route('me.permissions.store'), ['permission_type' => 'PERSONAL', 'start_at' => '2026-12-08T10:00', 'end_at' => '2026-12-08T12:00', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('me.permissions.store'), ['permission_type' => 'PERSONAL', 'start_at' => '2026-12-08T12:00', 'end_at' => '2026-12-08T10:00', 'reason' => 'x'])->assertSessionHasErrors('action');

    expect(PermissionRequest::count())->toBe(0);
});

it('RF-PER-02 no traslapa con un permiso o unas vacaciones aprobados', function () {
    $w = permissionWorld();
    permission($w['worker'], '2026-12-08 10:00', '2026-12-08 12:00', 'APPROVED');
    VacationRequest::create(['employee_id' => $w['worker']->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'requested_days' => 1, 'status' => 'APPROVED', 'requested_at' => now()]);
    signIn($w['workerUser']);

    $this->post(route('me.permissions.store'), ['permission_type' => 'PERSONAL', 'start_at' => '2026-12-08T11:00', 'end_at' => '2026-12-08T13:00', 'reason' => 'x'])->assertSessionHasErrors('action');
    $this->post(route('me.permissions.store'), ['permission_type' => 'PERSONAL', 'start_at' => '2026-12-10T09:00', 'end_at' => '2026-12-10T10:00', 'reason' => 'x'])->assertSessionHasErrors('action');

    expect(PermissionRequest::count())->toBe(1);
});

it('CA-ASI-10 y CA-PER-01 un permiso aprobado 10:00–12:00 hace nacer JUSTIFIED un retardo de 10:30', function () {
    $w = permissionWorld();
    permission($w['worker'], '2026-12-07 10:00', '2026-12-07 12:00', 'APPROVED');
    lateEntry($w['worker']);

    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07');

    $late = AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'LATE'))->firstOrFail();
    expect($late->status->value)->toBe('JUSTIFIED')->and($late->justification_type->value)->toBe('PERMISSION')->and($late->permission_request_id)->not->toBeNull();
});

it('RF-PER-04 aprobar después un permiso justifica el retardo ya generado', function () {
    $w = permissionWorld();
    lateEntry($w['worker']);
    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07');
    $request = permission($w['worker'], '2026-12-07 10:00', '2026-12-07 12:00');
    signIn($w['supervisor']);

    $this->post(route('requests.permissions.approve', $request))->assertSessionHasNoErrors();

    expect(AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'LATE'))->firstOrFail()->status->value)->toBe('JUSTIFIED');
});

it('un permiso que no incluye la hora del retardo no lo justifica', function () {
    $w = permissionWorld();
    lateEntry($w['worker']);
    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07');
    $request = permission($w['worker'], '2026-12-07 09:00', '2026-12-07 10:00');
    signIn($w['supervisor']);

    $this->post(route('requests.permissions.approve', $request));

    expect(AttendanceIncident::firstOrFail()->status->value)->toBe('OPEN');
});

it('un permiso que cubre toda la jornada justifica la falta y evita nuevas', function () {
    $w = permissionWorld();
    app(EvaluateDay::class)->handle($w['worker'], '2026-12-07');
    $request = permission($w['worker'], '2026-12-07 08:00', '2026-12-07 19:00');
    signIn($w['supervisor']);

    $this->post(route('requests.permissions.approve', $request));

    expect(AttendanceIncident::firstOrFail()->status->value)->toBe('JUSTIFIED');
});

it('RF-PER-03 rechazar exige comentario y el supervisor no resuelve el propio', function () {
    $w = permissionWorld();
    $request = permission($w['worker'], '2026-12-08 10:00', '2026-12-08 12:00');
    signIn($w['supervisor']);

    $this->post(route('requests.permissions.reject', $request), ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post(route('requests.permissions.reject', $request), ['comment' => 'Sin cobertura'])->assertSessionHasNoErrors();
    $this->post(route('requests.permissions.approve', $request))->assertSessionHasErrors('action'); // ya resuelta

    $own = permission(Employee::find($w['supervisor']->employee_id), '2026-12-09 10:00', '2026-12-09 11:00');
    $this->post(route('requests.permissions.approve', $own))->assertForbidden();
    expect($request->fresh()->status->value)->toBe('REJECTED');
});

it('RF-PER-05 el tipo sin goce queda marcado en la solicitud', function () {
    $w = permissionWorld();
    permission($w['worker'], '2026-12-08 10:00', '2026-12-08 12:00', 'PENDING', 'UNPAID');
    signIn($w['supervisor']);

    $this->get(route('requests.index'))->assertSee('Sin goce');
});

it('el empleado cancela su permiso pendiente y no el de otro', function () {
    $w = permissionWorld();
    $mine = permission($w['worker'], '2026-12-08 10:00', '2026-12-08 12:00');
    $other = permission(Employee::factory()->create(), '2026-12-08 10:00', '2026-12-08 12:00');
    signIn($w['workerUser']);

    $this->post(route('me.permissions.cancel', $other))->assertNotFound();
    $this->post(route('me.permissions.cancel', $mine))->assertSessionHasNoErrors();

    expect($mine->fresh()->status->value)->toBe('CANCELLED');
});
