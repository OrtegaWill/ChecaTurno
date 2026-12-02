<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateClosedDays;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Attendance\ComputeWorkedTime;
use App\Support\Attendance\PunchSequence;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00', 'America/Mexico_City'));
});

function correctionWorld(): array
{
    $boss = Employee::factory()->create();
    $supervisor = User::factory()->supervisor()->create(['employee_id' => $boss->id]);
    $worker = Employee::factory()->create(['supervisor_id' => $boss->id]);
    $stranger = Employee::factory()->create(['supervisor_id' => Employee::factory()->create()->id]);
    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $d) {
        $schedule->days()->create(['iso_weekday' => $d, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    EmployeeScheduleAssignment::create(['employee_id' => $worker->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);

    return ['supervisor' => $supervisor, 'worker' => $worker, 'stranger' => $stranger, 'admin' => User::factory()->admin()->create()];
}

function punchAt(Employee $e, string $event, string $local, int $seq): AttendanceRecord
{
    return AttendanceRecord::create(['employee_id' => $e->id, 'event_type' => $event, 'sequence_no' => $seq, 'local_work_date' => '2026-12-07', 'recorded_at' => CarbonImmutable::parse("2026-12-07 {$local}", 'America/Mexico_City')->utc(), 'timezone' => 'America/Mexico_City']);
}

function correctionUrl(Employee $e): string
{
    return route('corrections.store', [$e, '2026-12-07']);
}

it('RN-COR-02 el supervisor propone: queda PENDING y no altera las checadas efectivas', function () {
    $w = correctionWorld();
    punchAt($w['worker'], 'ENTRY', '09:00', 1);
    $exit = punchAt($w['worker'], 'EXIT', '18:00', 2);
    signIn($w['supervisor']);

    $this->post(correctionUrl($w['worker']), ['correction_type' => 'VOID', 'attendance_record_id' => $exit->id, 'reason' => 'Salida hecha por error'])->assertSessionHasNoErrors();

    $c = AttendanceCorrection::firstOrFail();
    expect($c->status)->toBe('PENDING')->and(AttendanceRecord::effective()->count())->toBe(2);
});

it('CA-ASI-07 una anulación aprobada deja de contar, sigue visible y queda en auditoría con autor y motivo', function () {
    $w = correctionWorld();
    punchAt($w['worker'], 'ENTRY', '09:00', 1);
    $exit = punchAt($w['worker'], 'EXIT', '18:00', 2);
    signIn($w['supervisor']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'VOID', 'attendance_record_id' => $exit->id, 'reason' => 'Salida hecha por error']);
    $c = AttendanceCorrection::firstOrFail();

    signIn($w['admin']);
    $this->post(route('corrections.approve', $c))->assertSessionHasNoErrors();

    expect(AttendanceRecord::effective()->pluck('id')->all())->not->toContain($exit->id)
        ->and(AttendanceRecord::count())->toBe(2)
        ->and($c->fresh()->approved_by_user_id)->toBe($w['admin']->id)
        ->and(AuditLog::where('action', 'correction.approved')->where('entity_id', $c->id)->exists())->toBeTrue();
    $this->get(route('corrections.day', [$w['worker'], '2026-12-07']))->assertOk()->assertSee('No (anulada)')->assertSee('Salida hecha por error');
});

it('el supervisor no aprueba correcciones (RN-COR-02)', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:00', 1);
    signIn($w['supervisor']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'ANNOTATION', 'attendance_record_id' => $entry->id, 'reason' => 'Aclaración de la entrada']);

    $this->post(route('corrections.approve', AttendanceCorrection::firstOrFail()))->assertForbidden();
    $this->post(route('corrections.reject', AttendanceCorrection::firstOrFail()), ['comment' => 'x'])->assertForbidden();
});

it('RN-COR-02 el administrador propone y se aprueba en el mismo acto con aviso en auditoría', function () {
    $w = correctionWorld();
    signIn($w['admin']);

    $this->post(correctionUrl($w['worker']), ['correction_type' => 'MANUAL_ENTRY', 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-07T09:05', 'reason' => 'Olvidó checar la entrada'])->assertSessionHasNoErrors();

    $c = AttendanceCorrection::firstOrFail();
    $record = AttendanceRecord::firstOrFail();
    expect($c->status)->toBe('APPROVED')->and($c->resulting_record_id)->toBe($record->id)->and($record->source)->toBe('ADMIN_CORRECTION')
        ->and($record->recorded_at->format('H:i'))->toBe('15:05')->and($record->device_id)->toBeNull()
        ->and(AuditLog::where('action', 'correction.auto_approved')->exists())->toBeTrue();
});

it('RN-COR-01 el motivo debe tener al menos 10 caracteres', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:00', 1);
    signIn($w['admin']);

    $this->post(correctionUrl($w['worker']), ['correction_type' => 'VOID', 'attendance_record_id' => $entry->id, 'reason' => 'corto'])->assertSessionHasErrors('reason');

    expect(AttendanceCorrection::count())->toBe(0);
});

it('RN-COR-03 no se permite dejar una secuencia inválida', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:00', 1);
    punchAt($w['worker'], 'EXIT', '18:00', 2);
    signIn($w['admin']);

    // Anular la entrada dejaría una salida sin entrada.
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'VOID', 'attendance_record_id' => $entry->id, 'reason' => 'Entrada hecha por error'])->assertSessionHasErrors('action');
    // Una segunda entrada seguida.
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'MANUAL_ENTRY', 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-07T10:00', 'reason' => 'Entrada duplicada'])->assertSessionHasErrors('action');

    expect(AttendanceCorrection::count())->toBe(0)->and(AttendanceRecord::count())->toBe(2);
});

it('la hora corregida no puede ser futura ni de otra fecha laboral', function () {
    $w = correctionWorld();
    signIn($w['admin']);

    $this->post(correctionUrl($w['worker']), ['correction_type' => 'MANUAL_ENTRY', 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-05T09:00', 'reason' => 'Fecha equivocada'])->assertSessionHasErrors('action');
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'MANUAL_ENTRY', 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-09T09:00', 'reason' => 'Hora futura aquí'])->assertSessionHasErrors('action');
});

it('RF-ASI-04 una checada manual de salida cierra la omitida y recalcula el día cerrado', function () {
    $w = correctionWorld();
    punchAt($w['worker'], 'ENTRY', '09:00', 1);
    app(EvaluateClosedDays::class)->handle();
    expect(AttendanceCorrection::count())->toBe(0);
    $incident = AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'MISSING_PUNCH'))->firstOrFail();
    expect($incident->status->value)->toBe('OPEN');

    signIn($w['admin']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'MANUAL_ENTRY', 'event_type' => 'EXIT', 'recorded_at' => '2026-12-07T18:00', 'reason' => 'Olvidó checar la salida'])->assertSessionHasNoErrors();

    $result = (new ComputeWorkedTime)->handle(AttendanceRecord::effective()->orderBy('recorded_at')->get());
    expect($incident->fresh()->status->value)->toBe('CLOSED')->and($incident->fresh()->review_comment)->toContain('Superada')
        ->and($result['minutes'])->toBe(540);
});

it('una sustitución que corrige la hora cierra el retardo anterior sin borrarlo', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:40', 1);
    punchAt($w['worker'], 'EXIT', '18:00', 2);
    app(EvaluateClosedDays::class)->handle();
    $late = AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'LATE'))->firstOrFail();

    signIn($w['admin']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'REPLACEMENT', 'attendance_record_id' => $entry->id, 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-07T09:00', 'reason' => 'El reloj estaba desfasado'])->assertSessionHasNoErrors();

    expect($late->fresh()->status->value)->toBe('CLOSED')
        ->and(AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'LATE'))->where('status', 'OPEN')->count())->toBe(0)
        ->and(AttendanceRecord::count())->toBe(3)->and(AttendanceRecord::effective()->count())->toBe(2);
});

it('un supervisor no corrige a empleados de otro equipo ni a sí mismo', function () {
    $w = correctionWorld();
    signIn($w['supervisor']);

    $this->get(route('corrections.day', [$w['stranger'], '2026-12-07']))->assertNotFound();
    $this->get(route('corrections.day', [Employee::find($w['supervisor']->employee_id), '2026-12-07']))->assertNotFound();
    $this->post(correctionUrl($w['stranger']), ['correction_type' => 'ANNOTATION', 'reason' => 'Intento ajeno de corregir'])->assertNotFound();
});

it('rechazar exige comentario y una corrección resuelta no se resuelve dos veces', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:00', 1);
    signIn($w['supervisor']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'ANNOTATION', 'attendance_record_id' => $entry->id, 'reason' => 'Aclaración de la entrada']);
    $c = AttendanceCorrection::firstOrFail();

    signIn($w['admin']);
    $this->post(route('corrections.reject', $c), ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post(route('corrections.reject', $c), ['comment' => 'No procede'])->assertSessionHasNoErrors();
    $this->post(route('corrections.approve', $c))->assertSessionHasErrors('action');

    expect($c->fresh()->status)->toBe('REJECTED')->and(AttendanceRecord::count())->toBe(1);
});

it('la checada original sigue siendo inmutable', function () {
    $w = correctionWorld();
    $entry = punchAt($w['worker'], 'ENTRY', '09:00', 1);

    expect(fn () => $entry->update(['event_type' => 'EXIT']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('una checada anulada ya no cuenta como último evento: se puede volver a checar la salida', function () {
    $w = correctionWorld();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:30:00', 'America/Mexico_City'));
    punchAt($w['worker'], 'ENTRY', '09:00', 1);
    $exit = punchAt($w['worker'], 'EXIT', '10:00', 2);
    signIn($w['admin']);
    $this->post(correctionUrl($w['worker']), ['correction_type' => 'VOID', 'attendance_record_id' => $exit->id, 'reason' => 'Salida accidental']);

    $state = app(PunchSequence::class)->for($w['worker'], now());

    expect($state->open)->toBeTrue()->and($state->allowed[0]->value)->toBe('EXIT');
});
