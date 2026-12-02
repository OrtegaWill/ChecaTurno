<?php

declare(strict_types=1);

use App\Models\AttendanceIncident;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\IncidentType;
use App\Models\User;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;

beforeEach(fn () => $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]));

function incidentWorld(): array
{
    $boss = Employee::factory()->create();
    $supervisor = User::factory()->supervisor()->create(['employee_id' => $boss->id]);
    $worker = Employee::factory()->create(['supervisor_id' => $boss->id]);
    $workerUser = User::factory()->employee()->create(['employee_id' => $worker->id]);
    $stranger = Employee::factory()->create(['supervisor_id' => Employee::factory()->create()->id]);

    return compact('boss', 'supervisor', 'worker', 'workerUser', 'stranger');
}

function incidentFor(Employee $e, string $code = 'ABSENCE', string $status = 'OPEN'): AttendanceIncident
{
    return AttendanceIncident::create([
        'employee_id' => $e->id, 'incident_type_id' => IncidentType::where('code', $code)->value('id'), 'incident_date' => '2026-12-07',
        'source' => 'SYSTEM', 'auto_key' => '', 'description' => 'Incidencia de prueba', 'status' => $status,
    ]);
}

it('RF-INC-01 el supervisor justifica una incidencia de su equipo con comentario y queda en auditoría', function () {
    $w = incidentWorld();
    $incident = incidentFor($w['worker']);
    signIn($w['supervisor']);

    $this->post(route('incidents.justify', $incident), ['justification_type' => 'MEDICAL_LEAVE', 'comment' => 'Folio IMSS 12345'])->assertSessionHasNoErrors();

    $fresh = $incident->fresh();
    expect($fresh->status->value)->toBe('JUSTIFIED')->and($fresh->justification_type->value)->toBe('MEDICAL_LEAVE')
        ->and($fresh->reviewed_by_user_id)->toBe($w['supervisor']->id)->and($fresh->review_comment)->toBe('Folio IMSS 12345')
        ->and(AuditLog::where('action', 'incident.justified')->count())->toBe(1);
});

it('RF-INC-01 el comentario es obligatorio y rechazar deja la incidencia como injustificada', function () {
    $w = incidentWorld();
    $incident = incidentFor($w['worker']);
    signIn($w['supervisor']);

    $this->post(route('incidents.justify', $incident), ['justification_type' => 'OTHER', 'comment' => ''])->assertSessionHasErrors('comment');
    $this->post(route('incidents.reject', $incident), ['comment' => 'Sin evidencia'])->assertSessionHasNoErrors();
    $this->post(route('incidents.justify', $incident), ['justification_type' => 'OTHER', 'comment' => 'Otro intento'])->assertSessionHasErrors('action');

    expect($incident->fresh()->status->value)->toBe('REJECTED');
});

it('RN-ROL-02 el supervisor no revisa las propias; el administrador sí', function () {
    $w = incidentWorld();
    $own = incidentFor($w['boss']);
    signIn($w['supervisor']);

    $this->post(route('incidents.justify', $own), ['justification_type' => 'OTHER', 'comment' => 'Yo mismo'])->assertForbidden();

    signIn(User::factory()->admin()->create());
    $this->post(route('incidents.justify', $own), ['justification_type' => 'OTHER', 'comment' => 'Autorizada'])->assertSessionHasNoErrors();
    expect($own->fresh()->status->value)->toBe('JUSTIFIED');
});

it('una incidencia de otro equipo responde 404 al supervisor', function () {
    $w = incidentWorld();
    $theirs = incidentFor($w['stranger']);
    signIn($w['supervisor']);

    $this->get(route('incidents.show', $theirs))->assertNotFound();
    $this->post(route('incidents.justify', $theirs), ['justification_type' => 'OTHER', 'comment' => 'x'])->assertNotFound();
});

it('RF-INC-04 el empleado ve y consulta las suyas pero no las revisa', function () {
    $w = incidentWorld();
    $mine = incidentFor($w['worker']);
    $other = incidentFor($w['stranger']);
    signIn($w['workerUser']);

    $this->get(route('incidents.index'))->assertOk()->assertSee($w['worker']->fullName())->assertDontSee($w['stranger']->fullName());
    $this->get(route('incidents.show', $mine))->assertOk()->assertDontSee('Dejar como injustificada');
    $this->get(route('incidents.show', $other))->assertNotFound();
    $this->post(route('incidents.justify', $mine), ['justification_type' => 'OTHER', 'comment' => 'x'])->assertForbidden();
});

it('RF-INC-04 la bandeja abre con las pendientes y filtra por estado y tipo', function () {
    $w = incidentWorld();
    incidentFor($w['worker'], 'ABSENCE', 'OPEN');
    AttendanceIncident::create(['employee_id' => $w['worker']->id, 'incident_type_id' => IncidentType::where('code', 'LATE')->value('id'), 'incident_date' => '2026-12-08', 'source' => 'SYSTEM', 'auto_key' => '1', 'description' => 'Retardo ya resuelto', 'status' => 'JUSTIFIED']);
    signIn($w['supervisor']);

    expect($this->get(route('incidents.index'))->viewData('incidents')->pluck('status')->map->value->all())->toBe(['OPEN']);
    expect($this->get(route('incidents.index', ['estado' => 'ALL']))->viewData('incidents'))->toHaveCount(2);
    $byType = $this->get(route('incidents.index', ['estado' => 'ALL', 'tipo' => IncidentType::where('code', 'LATE')->value('id')]))->viewData('incidents');
    expect($byType)->toHaveCount(1)->and($byType->first()->type->code)->toBe('LATE');
});

it('RF-INC-03 supervisor y administrador capturan incidencias manuales; el empleado no', function () {
    $w = incidentWorld();
    $typeId = IncidentType::where('code', 'OTHER')->value('id');
    $data = ['employee_id' => $w['worker']->id, 'incident_type_id' => $typeId, 'incident_date' => '2026-12-01', 'description' => 'Salió sin avisar'];

    signIn($w['supervisor']);
    $this->post(route('incidents.store'), $data)->assertRedirect();
    $incident = AttendanceIncident::firstOrFail();
    expect($incident->source)->toBe('MANUAL')->and($incident->created_by_user_id)->toBe($w['supervisor']->id)->and($incident->status->value)->toBe('OPEN');

    $this->post(route('incidents.store'), ['employee_id' => $w['stranger']->id] + $data)->assertForbidden();
    $this->post(route('incidents.store'), ['employee_id' => $w['boss']->id] + $data)->assertForbidden(); // no las propias

    signIn($w['workerUser']);
    $this->post(route('incidents.store'), $data)->assertForbidden();
    $this->get(route('incidents.create'))->assertForbidden();
});
