<?php

declare(strict_types=1);

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Fase 8, rendimiento (RF-DASH-02, ADR-009): el número de consultas de un reporte no debe crecer con la plantilla.
 * Un reporte por empleado (N+1) pasaría de segundos a minutos en hosting compartido.
 */

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'America/Mexico_City'));
});

/** Crea $count empleados con horario y una semana de checadas (5 días, entrada y salida). */
function seedStaff(int $count): void
{
    $schedule = WorkSchedule::create(['name' => 'Oficina '.uniqid(), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $d) {
        $schedule->days()->create(['iso_weekday' => $d, 'start_time' => '09:00', 'end_time' => '18:00']);
    }

    $rows = [];
    foreach (Employee::factory()->count($count)->create() as $employee) {
        EmployeeScheduleAssignment::create(['employee_id' => $employee->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $date) {
            foreach ([['ENTRY', '09:00', 1], ['EXIT', '18:00', 2]] as [$event, $time, $seq]) {
                $rows[] = [
                    'employee_id' => $employee->id, 'event_type' => $event, 'sequence_no' => $seq, 'local_work_date' => $date,
                    'recorded_at' => CarbonImmutable::parse("{$date} {$time}", 'America/Mexico_City')->utc()->toDateTimeString(),
                    'timezone' => 'America/Mexico_City', 'created_at' => now(),
                ];
            }
        }
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('attendance_records')->insert($chunk);
    }
}

/** @return array{0: int, 1: int} consultas y filas de la prenómina */
function payrollQueries(): array
{
    $admin = User::factory()->admin()->create();
    $filters = ReportFilters::fromInput(['desde' => '2026-12-07', 'hasta' => '2026-12-13'], '2026-12-14');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $table = app(ReportBuilder::class)->build($admin, 'prenomina', $filters);
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return [$count, count($table->rows)];
}

it('la prenómina no necesita más consultas con 40 empleados que con 5', function () {
    seedStaff(5);
    [$few, $rowsFew] = payrollQueries();

    seedStaff(35);
    [$many, $rowsMany] = payrollQueries();

    expect($rowsFew)->toBe(5)->and($rowsMany)->toBe(40)
        ->and($many)->toBeLessThanOrEqual($few, "5 empleados: {$few} consultas; 40 empleados: {$many}");
});

it('RF-DASH-02 el panel del administrador no multiplica consultas por empleado', function () {
    $admin = User::factory()->admin()->create();
    $queries = function () use ($admin): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->withSession(['auth_role_id' => $admin->role_id])->get(route('admin.dashboard'))->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    seedStaff(5);
    $few = $queries();
    seedStaff(35);
    $many = $queries();

    expect($many)->toBeLessThanOrEqual($few + 2, "5 empleados: {$few} consultas; 40 empleados: {$many}");
});

it('la prenómina de 100 empleados con una semana de checadas se calcula en menos de 5 s', function () {
    seedStaff(100);
    expect(AttendanceRecord::count())->toBe(1000);

    $start = microtime(true);
    [, $rows] = payrollQueries();
    $seconds = microtime(true) - $start;

    expect($rows)->toBe(100)->and($seconds)->toBeLessThan(5.0);
});
