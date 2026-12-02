<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateClosedDays;
use App\Actions\Attendance\EvaluateDay;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\Holiday;
use App\Models\WorkSchedule;
use App\Support\Attendance\DayCoverage;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]));

function scheduled(): Employee
{
    $employee = Employee::factory()->create(['nip_hash' => Hash::make('581937'), 'nip_must_change' => false]);
    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $day) {
        $schedule->days()->create(['iso_weekday' => $day, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    EmployeeScheduleAssignment::create(['employee_id' => $employee->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);

    return $employee;
}

/** Inserta una checada directamente (hora local del lunes 2026-12-07 o del día dado). */
function record(Employee $employee, string $event, string $local, string $date = '2026-12-07', int $seq = 1): void
{
    AttendanceRecord::create([
        'employee_id' => $employee->id, 'event_type' => $event, 'sequence_no' => $seq, 'local_work_date' => $date,
        'recorded_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'timezone' => 'America/Mexico_City',
    ]);
}

function codes(): array
{
    return AttendanceIncident::with('type')->get()->map(fn ($i) => $i->type->code)->sort()->values()->all();
}

it('CA-ASI-02 un día laboral sin ninguna checada genera ABSENCE', function () {
    $employee = scheduled();

    expect(app(EvaluateDay::class)->handle($employee, '2026-12-07'))->toBe(1)->and(codes())->toBe(['ABSENCE']);
});

it('CA-ASI-03 un día cubierto por vacaciones o permiso no genera falta', function () {
    $employee = scheduled();
    app()->instance(DayCoverage::class, new class extends DayCoverage
    {
        public function covers(Employee $employee, string $workDate): bool
        {
            return true;
        }
    });

    app(EvaluateDay::class)->handle($employee, '2026-12-07');

    expect(AttendanceIncident::count())->toBe(0);
});

it('CA-ASI-04 entrada sin salida genera MISSING_PUNCH', function () {
    $employee = scheduled();
    record($employee, 'ENTRY', '2026-12-07 09:00:00');

    app(EvaluateDay::class)->handle($employee, '2026-12-07');

    expect(codes())->toBe(['MISSING_PUNCH']);
});

it('genera LATE con los minutos desde la entrada esperada y EARLY_EXIT informativa', function () {
    $employee = scheduled();
    record($employee, 'ENTRY', '2026-12-07 09:25:00');
    record($employee, 'EXIT', '2026-12-07 17:30:00', seq: 2);

    app(EvaluateDay::class)->handle($employee, '2026-12-07');

    expect(codes())->toBe(['EARLY_EXIT', 'LATE'])
        ->and(AttendanceIncident::whereHas('type', fn ($q) => $q->where('code', 'LATE'))->value('description'))->toContain('25 min');
});

it('CA-ASI-09 salir después de la hora no genera ninguna incidencia ni horas extra', function () {
    $employee = scheduled();
    record($employee, 'ENTRY', '2026-12-07 09:00:00');
    record($employee, 'EXIT', '2026-12-07 19:30:00', seq: 2);

    app(EvaluateDay::class)->handle($employee, '2026-12-07');

    expect(AttendanceIncident::count())->toBe(0);
});

it('CA-ASI-08 una checada en festivo no da falta ni retardo y marca HOLIDAY_WORKED', function () {
    $employee = scheduled();
    Holiday::create(['holiday_date' => '2026-12-07', 'name' => 'Festivo de prueba']);
    record($employee, 'ENTRY', '2026-12-07 11:00:00');
    record($employee, 'EXIT', '2026-12-07 15:00:00', seq: 2);

    app(EvaluateDay::class)->handle($employee, '2026-12-07');

    expect(codes())->toBe(['HOLIDAY_WORKED']);
});

it('un festivo sin checadas no genera falta y un descanso trabajado marca REST_DAY_WORKED', function () {
    $employee = scheduled();
    Holiday::create(['holiday_date' => '2026-12-07', 'name' => 'Festivo de prueba']);
    app(EvaluateDay::class)->handle($employee, '2026-12-07');
    expect(AttendanceIncident::count())->toBe(0);

    record($employee, 'ENTRY', '2026-12-06 10:00:00', '2026-12-06'); // domingo
    record($employee, 'EXIT', '2026-12-06 14:00:00', '2026-12-06', 2);
    app(EvaluateDay::class)->handle($employee, '2026-12-06');

    expect(codes())->toBe(['REST_DAY_WORKED']);
});

it('RN-ASI-09 sin horario vigente no hay evaluación', function () {
    $employee = Employee::factory()->create();

    expect(app(EvaluateDay::class)->handle($employee, '2026-12-07'))->toBe(0);
});

it('CA-ASI-06 el cierre diario ejecutado dos veces deja una incidencia por empleado, día y tipo', function () {
    $employee = scheduled();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 20:00:00', 'America/Mexico_City')); // pasó 18:00 + 60 min

    $first = app(EvaluateClosedDays::class)->handle();
    $second = app(EvaluateClosedDays::class)->handle();

    expect($first['incidents'])->toBeGreaterThanOrEqual(1)->and($second['incidents'])->toBe(0)
        ->and(AttendanceIncident::where('employee_id', $employee->id)->whereDate('incident_date', '2026-12-07')->count())->toBe(1);
});

it('RF-ASI-01 el día no se evalúa antes de la salida esperada más la gracia', function () {
    scheduled();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 18:30:00', 'America/Mexico_City'));

    app(EvaluateClosedDays::class)->handle();

    expect(AttendanceIncident::whereDate('incident_date', '2026-12-07')->count())->toBe(0);
});

it('RF-ASI-05 al reanudarse recupera los días pendientes de hasta 14 días', function () {
    scheduled();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00:00', 'America/Mexico_City'));

    app(EvaluateClosedDays::class)->handle();

    // Lun 7 y mar 8 y mié 9 (laborales) quedan evaluados como falta; el resto del periodo es previo al alta (2026-01-05).
    expect(AttendanceIncident::whereDate('incident_date', '2026-12-07')->exists())->toBeTrue()
        ->and(AttendanceIncident::whereDate('incident_date', '2026-12-09')->exists())->toBeTrue();
});
