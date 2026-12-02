<?php

declare(strict_types=1);

use App\Actions\Attendance\EvaluateDay;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\Holiday;
use App\Models\PayrollExport;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Models\VacationRequest;
use App\Models\WorkSchedule;
use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportCatalog;
use App\Support\Reports\ReportFilters;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed([SystemSettingSeeder::class, IncidentTypeSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'America/Mexico_City')); // lunes: la semana 7 al 13 ya cerró
});

/** Semana 07/12 al 13/12/2026: el trabajador llega a tiempo el lunes, 30 min tarde el martes y falta el miércoles. */
function reportWorld(): array
{
    $boss = Employee::factory()->create(['first_name' => 'Jefa', 'last_name' => 'Mendoza', 'second_last_name' => 'Ruiz']);
    $worker = Employee::factory()->create(['first_name' => 'Ana', 'last_name' => 'Pérez', 'second_last_name' => 'Soto', 'supervisor_id' => $boss->id]);
    $stranger = Employee::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Ajena', 'second_last_name' => 'Luna', 'supervisor_id' => Employee::factory()->create()->id]);

    $schedule = WorkSchedule::create(['name' => 'Oficina '.Str::random(5), 'late_tolerance_minutes' => 10]);
    foreach ([1, 2, 3, 4, 5] as $d) {
        $schedule->days()->create(['iso_weekday' => $d, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    foreach ([$worker, $stranger] as $e) {
        EmployeeScheduleAssignment::create(['employee_id' => $e->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);
    }

    repPunch($worker, 'ENTRY', '2026-12-07', '09:00', 1);
    repPunch($worker, 'EXIT', '2026-12-07', '18:00', 2);
    repPunch($worker, 'ENTRY', '2026-12-08', '09:30', 1);
    repPunch($worker, 'EXIT', '2026-12-08', '18:00', 2);
    repPunch($stranger, 'ENTRY', '2026-12-07', '09:00', 1);
    repPunch($stranger, 'EXIT', '2026-12-07', '18:00', 2);
    foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $date) {
        app(EvaluateDay::class)->handle($worker, $date);
        app(EvaluateDay::class)->handle($stranger, $date);
        foreach ([$worker, $stranger] as $e) { // el cierre diario ya evaluó el día: una corrección debe rehacerlo (RF-ASI-04)
            DB::table('attendance_day_evaluations')->insert(['employee_id' => $e->id, 'work_date' => $date, 'evaluated_at' => now()]);
        }
    }

    return [
        'boss' => $boss, 'worker' => $worker, 'stranger' => $stranger,
        'admin' => User::factory()->admin()->create(),
        'supervisor' => User::factory()->supervisor()->create(['employee_id' => $boss->id]),
        'workerUser' => User::factory()->create(['employee_id' => $worker->id]),
    ];
}

function repPunch(Employee $e, string $event, string $date, string $local, int $seq): AttendanceRecord
{
    return AttendanceRecord::create([
        'employee_id' => $e->id, 'event_type' => $event, 'sequence_no' => $seq, 'local_work_date' => $date,
        'recorded_at' => CarbonImmutable::parse("{$date} {$local}", 'America/Mexico_City')->utc(), 'timezone' => 'America/Mexico_City',
    ]);
}

function weekFilters(array $extra = []): ReportFilters
{
    return ReportFilters::fromInput(['desde' => '2026-12-07', 'hasta' => '2026-12-13'] + $extra, '2026-12-14');
}

/** @return array<string, string> la fila del reporte cuyo primer valor coincide con las columnas dadas */
function repRow(ReportTable $table, array $where): array
{
    foreach ($table->rows as $row) {
        $assoc = array_combine($table->columns, $row);
        if (array_intersect_assoc($where, $assoc) === $where) {
            return $assoc;
        }
    }

    return [];
}

it('RN-REP-01 / RN-REP-05 la asistencia semanal sale de checadas, horarios e incidencias, con HH:MM y dd/mm/aaaa', function () {
    $w = reportWorld();
    $table = app(ReportBuilder::class)->build($w['admin'], 'asistencia', weekFilters(['empleado' => $w['worker']->id]));

    expect($table->rows)->toHaveCount(7)
        ->and(repRow($table, ['Fecha' => '07/12/2026']))->toMatchArray(['Empleado' => 'Ana Pérez Soto', 'Día' => 'Lunes', 'Entrada' => '09:00', 'Salida' => '18:00', 'Horas trabajadas' => '09:00', 'Horas programadas' => '09:00'])
        ->and(repRow($table, ['Fecha' => '08/12/2026'])['Marcas'])->toContain('Retardo')
        ->and(repRow($table, ['Fecha' => '09/12/2026']))->toMatchArray(['Entrada' => '', 'Horas trabajadas' => '', 'Horas programadas' => '09:00'])
        ->and(repRow($table, ['Fecha' => '09/12/2026'])['Marcas'])->toContain('Falta')
        ->and(repRow($table, ['Fecha' => '12/12/2026'])['Marcas'])->toBe('Descanso');
});

it('CA-REP-01 una corrección aprobada muestra la hora corregida con el marcador y el original sigue consultable', function () {
    $w = reportWorld();
    $original = AttendanceRecord::where('employee_id', $w['worker']->id)->where('local_work_date', '2026-12-08')->where('event_type', 'ENTRY')->firstOrFail();
    signIn($w['admin']);
    $this->post(route('corrections.store', [$w['worker'], '2026-12-08']), ['correction_type' => 'REPLACEMENT', 'attendance_record_id' => $original->id, 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-08T09:00', 'reason' => 'El reloj estaba desfasado'])->assertSessionHasNoErrors();

    $builder = app(ReportBuilder::class);
    $day = repRow($builder->build($w['admin'], 'asistencia', weekFilters(['empleado' => $w['worker']->id])), ['Fecha' => '08/12/2026']);
    $punches = $builder->build($w['admin'], 'checadas', weekFilters(['empleado' => $w['worker']->id]));

    expect($day)->toMatchArray(['Entrada' => '09:00', 'Horas trabajadas' => '09:00'])
        ->and($day['Marcas'])->toContain('Corregido')->not->toContain('Retardo') // la incidencia quedó superada
        ->and(repRow($punches, ['Fecha laboral' => '08/12/2026', 'Estado' => 'Sustituida por corrección'])['Motivo de la corrección'])->toBe('El reloj estaba desfasado')
        ->and(repRow($punches, ['Fecha laboral' => '08/12/2026', 'Origen' => 'Corrección del administrador'])['Estado'])->toBe('Vigente');

    $this->get(route('reports.show', ['key' => 'asistencia', 'desde' => '2026-12-07', 'hasta' => '2026-12-13']))
        ->assertOk()->assertSee('Corregido')->assertSee(route('corrections.day', [$w['worker']->id, '2026-12-08']), false);
});

it('CA-REP-02 un supervisor solo ve a su equipo, ni por filtros ni manipulando la URL', function () {
    $w = reportWorld();
    $builder = app(ReportBuilder::class);

    $table = $builder->build($w['supervisor'], 'resumen', weekFilters());
    expect(collect($table->rows)->pluck(0)->all())->toBe(['Ana Pérez Soto']);

    signIn($w['supervisor']);
    $this->get(route('reports.show', ['key' => 'resumen', 'empleado' => $w['stranger']->id]))->assertNotFound();
    $this->get(route('reports.show', ['key' => 'resumen']))->assertOk()->assertSee('Ana Pérez Soto')->assertDontSee('Zoe Ajena Luna');
    $this->post(route('reports.export', 'asistencia'), ['formato' => 'xlsx', 'empleado' => $w['stranger']->id])->assertNotFound();
    expect(AuditLog::where('action', 'report.exported')->count())->toBe(0);

    // La prenómina de toda la empresa es solo del administrador (SPEC-01).
    $this->get(route('reports.show', 'prenomina'))->assertForbidden();
    $this->post(route('reports.export', 'prenomina'), ['formato' => 'xlsx'])->assertForbidden();
});

it('un empleado no entra a los reportes pero ve «Mis registros» con solo sus datos', function () {
    $w = reportWorld();
    signIn($w['workerUser']);

    $this->get(route('reports.index'))->assertForbidden();
    $this->get(route('reports.show', 'asistencia'))->assertForbidden();
    $this->get(route('me.records', ['desde' => '2026-12-07', 'hasta' => '2026-12-13']))->assertOk()->assertSee('Ana Pérez Soto')->assertDontSee('Zoe Ajena Luna');
    $this->get(route('me.records', ['empleado' => $w['stranger']->id]))->assertSessionHasErrors('empleado');
});

it('la prenómina resume días, horas, retardos, faltas y marcas sin cálculo de pagos adicionales (RN-REP-03)', function () {
    $w = reportWorld();
    $table = app(ReportBuilder::class)->build($w['admin'], ReportCatalog::PAYROLL, weekFilters(['empleado' => $w['worker']->id]));
    $row = repRow($table, ['Empleado' => 'Ana Pérez Soto']);

    expect($row)->toMatchArray([
        'Días laborados' => '2', 'Horas trabajadas' => '17:30', 'Horas programadas' => '45:00', 'Diferencia' => '-27:30',
        'Retardos' => '1', 'Retardos justificados' => '0', 'Faltas justificadas' => '0', 'Faltas injustificadas' => '1',
        'Vacaciones (días)' => '0', 'Festivos trabajados' => '0', 'Descansos trabajados' => '0',
    ]);
});

it('RN-REP-06 la prenómina avisa de las incidencias sin revisar y no impide exportar', function () {
    $w = reportWorld();
    $open = AttendanceIncident::where('status', 'OPEN')->whereIn('employee_id', [$w['worker']->id, $w['stranger']->id])->count();
    expect($open)->toBeGreaterThan(0);

    signIn($w['admin']);
    $this->get(route('reports.show', ['key' => 'prenomina', 'desde' => '2026-12-07', 'hasta' => '2026-12-13']))
        ->assertOk()->assertSee('incidencias sin revisar')->assertSee('Exportar a Excel');
    $this->post(route('reports.export', 'prenomina'), ['formato' => 'xlsx', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();
});

it('CA-REP-03 el Excel coincide fila por fila con la pantalla y trae el encabezado de RF-EXP-02', function () {
    $w = reportWorld();
    signIn($w['admin']);

    $response = $this->post(route('reports.export', 'prenomina'), ['formato' => 'xlsx', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    $cells = $sheet->toArray(null, false, false, false);
    $table = app(ReportBuilder::class)->build($w['admin'], 'prenomina', weekFilters());

    expect($cells[0][0])->toBe('Bella Qeen')
        ->and($cells[2][0])->toBe('Periodo: 07/12/2026 al 13/12/2026')
        ->and($cells[3][0])->toContain('Generado el 14/12/2026 12:00 por '.$w['admin']->name);

    $headingAt = collect($cells)->search(fn ($row) => ($row[0] ?? null) === 'Núm.');
    $dataRows = array_slice($cells, $headingAt + 1, count($table->rows));
    expect(array_slice($cells[$headingAt], 0, count($table->columns)))->toBe($table->columns);
    foreach ($table->rows as $i => $expected) {
        expect(array_map('strval', array_slice($dataRows[$i], 0, count($expected))))->toBe($expected);
    }
});

it('CA-REP-04 cada exportación genera una entrada de auditoría y la de prenómina queda registrada', function () {
    $w = reportWorld();
    signIn($w['admin']);

    $this->post(route('reports.export', 'asistencia'), ['formato' => 'pdf', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();
    $this->post(route('reports.export', 'prenomina'), ['formato' => 'xlsx', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();

    $report = AuditLog::where('action', 'report.exported')->sole();
    $payroll = AuditLog::where('action', 'payroll.exported')->sole();
    expect($report->user_id)->toBe($w['admin']->id)->and($report->new_values['filters'])->toMatchArray(['desde' => '2026-12-07', 'hasta' => '2026-12-13'])
        ->and($payroll->entity_type)->toBe('PayrollExport')
        ->and(PayrollExport::sole())->user_id->toBe($w['admin']->id)
        ->and(PayrollExport::sole()->employee_ids)->toContain($w['worker']->id, $w['stranger']->id)
        ->and(PayrollExport::sole()->period_start->toDateString())->toBe('2026-12-07');
});

it('RF-EXP-01 el PDF se entrega como descarga privada y es un PDF válido', function () {
    $w = reportWorld();
    signIn($w['admin']);

    $response = $this->post(route('reports.export', 'resumen'), ['formato' => 'pdf', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

it('CA-REP-05 ningún reporte contiene horas extra', function () {
    $w = reportWorld();
    foreach (array_keys(ReportCatalog::all()) as $key) {
        $table = app(ReportBuilder::class)->build($w['admin'], $key, weekFilters());
        $text = mb_strtolower(json_encode([$table->title, $table->columns, $table->notices, $table->notes], JSON_UNESCAPED_UNICODE));
        expect($text)->not->toContain('extra')->and($text)->not->toContain('doble')->and($text)->not->toContain('triple');
    }
});

it('CA-REP-06 un nombre que empieza con = aparece como texto en el Excel y no se ejecuta', function () {
    $w = reportWorld();
    Employee::query()->whereKey($w['worker']->id)->update(['first_name' => '=HYPERLINK("http://malo.example","clic")']);
    signIn($w['admin']);

    $response = $this->post(route('reports.export', 'asistencia'), ['formato' => 'xlsx', 'desde' => '2026-12-07', 'hasta' => '2026-12-13', 'empleado' => $w['worker']->id])->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    $cell = $sheet->getCell('A7'); // primera fila de datos: A1 empresa, A2 título, A3 periodo, A4 generado, A5 vacía, A6 encabezados

    expect($cell->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($cell->getValue())->toStartWith("'=HYPERLINK")
        ->and($cell->isFormula())->toBeFalse();
});

it('RNF-EXP-01 solo se prefija el texto peligroso; la diferencia negativa de horas calculada queda intacta', function () {
    expect(ReportTable::safeCell('=1+1'))->toBe("'=1+1")
        ->and(ReportTable::safeCell('+52 55'))->toBe("'+52 55")
        ->and(ReportTable::safeCell('-cmd'))->toBe("'-cmd")
        ->and(ReportTable::safeCell('@SUM(A1)'))->toBe("'@SUM(A1)")
        ->and(ReportTable::safeCell('-27:30'))->toBe('-27:30')
        ->and(ReportTable::safeCell('Ana Pérez'))->toBe('Ana Pérez');
});

it('RN-COR-06 corregir un periodo ya exportado se permite pero avisa «este periodo ya fue exportado» (D-11)', function () {
    $w = reportWorld();
    signIn($w['admin']);
    $url = route('corrections.store', [$w['worker'], '2026-12-08']);
    $original = AttendanceRecord::where('employee_id', $w['worker']->id)->where('local_work_date', '2026-12-08')->where('event_type', 'ENTRY')->firstOrFail();

    $this->get(route('corrections.day', [$w['worker'], '2026-12-08']))->assertOk()->assertDontSee('ya fue exportado');

    $this->post(route('reports.export', 'prenomina'), ['formato' => 'xlsx', 'desde' => '2026-12-07', 'hasta' => '2026-12-13'])->assertOk();

    $this->get(route('corrections.day', [$w['worker'], '2026-12-08']))->assertOk()->assertSee('Este periodo ya fue exportado');
    $this->post($url, ['correction_type' => 'REPLACEMENT', 'attendance_record_id' => $original->id, 'event_type' => 'ENTRY', 'recorded_at' => '2026-12-08T09:00', 'reason' => 'Reloj desfasado'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s) => str_contains($s, 'Corrección aplicada') && str_contains($s, 'Este periodo ya fue exportado'));

    // La prenómina avisa además cuántas correcciones se aprobaron después de exportar.
    $this->get(route('reports.show', ['key' => 'prenomina', 'desde' => '2026-12-07', 'hasta' => '2026-12-13']))
        ->assertOk()->assertSee('Este periodo ya fue exportado')->assertSee('se aprobó 1 corrección');

    // Otra semana no exportada: sin aviso.
    repPunch($w['worker'], 'ENTRY', '2026-12-01', '09:00', 1);
    $this->get(route('corrections.day', [$w['worker'], '2026-12-01']))->assertOk()->assertDontSee('ya fue exportado');
});

it('un periodo mayor al máximo se rechaza con un mensaje claro', function () {
    $w = reportWorld();
    signIn($w['admin']);

    $this->get(route('reports.show', ['key' => 'resumen', 'desde' => '2026-01-01', 'hasta' => '2026-12-31']))->assertSessionHasErrors('hasta');
    $this->get(route('reports.show', ['key' => 'resumen', 'desde' => '2026-12-10', 'hasta' => '2026-12-01']))->assertSessionHasErrors('hasta');
});

it('todos los reportes abren para el administrador y filtran por estatus', function () {
    $w = reportWorld();
    signIn($w['admin']);

    foreach (array_keys(ReportCatalog::all()) as $key) {
        $this->get(route('reports.show', ['key' => $key, 'desde' => '2026-12-07', 'hasta' => '2026-12-13']))->assertOk();
    }

    $faltas = app(ReportBuilder::class)->build($w['admin'], 'faltas', weekFilters(['estatus' => 'JUSTIFIED']));
    $sin = app(ReportBuilder::class)->build($w['admin'], 'faltas', weekFilters(['estatus' => 'UNJUSTIFIED']));
    expect($faltas->rows)->toBeEmpty()->and($sin->rows)->toHaveCount(3); // 09/12 de cada trabajador y 08/12 de la ajena

    $this->get(route('reports.show', ['key' => 'faltas', 'estatus' => 'INVENTADO']))->assertSessionHasErrors('estatus');
});

it('retardos: minutos desde la hora de entrada y estado de justificación', function () {
    $w = reportWorld();
    $table = app(ReportBuilder::class)->build($w['admin'], 'retardos', weekFilters(['empleado' => $w['worker']->id]));

    expect($table->rows)->toHaveCount(1)
        ->and(repRow($table, ['Fecha' => '08/12/2026']))->toMatchArray(['Empleado' => 'Ana Pérez Soto', 'Minutos de retardo' => '30', 'Estado' => 'Pendiente de revisión']);
});

it('vacaciones, permisos y festivos se marcan y la prenómina los cuenta sin pagos adicionales', function () {
    $w = reportWorld();
    $admin = $w['admin'];
    Holiday::create(['holiday_date' => '2026-12-10', 'name' => 'Festivo de prueba', 'is_paid' => true]);
    VacationRequest::create(['employee_id' => $w['worker']->id, 'start_date' => '2026-12-11', 'end_date' => '2026-12-11', 'requested_days' => 1, 'status' => 'APPROVED', 'requested_at' => now()]);
    PermissionRequest::create([
        'employee_id' => $w['worker']->id, 'permission_type' => 'UNPAID', 'reason' => 'Trámite',
        'start_at' => CarbonImmutable::parse('2026-12-09 09:00', 'America/Mexico_City')->utc(), 'end_at' => CarbonImmutable::parse('2026-12-09 18:00', 'America/Mexico_City')->utc(),
        'status' => 'APPROVED', 'requested_at' => now(),
    ]);
    repPunch($w['worker'], 'ENTRY', '2026-12-12', '10:00', 1); // sábado: descanso trabajado
    repPunch($w['worker'], 'EXIT', '2026-12-12', '14:00', 2);

    $builder = app(ReportBuilder::class);
    $days = $builder->build($admin, 'asistencia', weekFilters(['empleado' => $w['worker']->id]));
    expect(repRow($days, ['Fecha' => '10/12/2026'])['Marcas'])->toBe('Festivo (Festivo de prueba)')
        ->and(repRow($days, ['Fecha' => '10/12/2026'])['Horas programadas'])->toBe('')
        ->and(repRow($days, ['Fecha' => '11/12/2026'])['Marcas'])->toBe('Vacaciones')
        ->and(repRow($days, ['Fecha' => '09/12/2026'])['Marcas'])->toContain('Permiso sin goce');

    $row = repRow($builder->build($admin, ReportCatalog::PAYROLL, weekFilters(['empleado' => $w['worker']->id])), ['Empleado' => 'Ana Pérez Soto']);
    expect($row)->toMatchArray(['Vacaciones (días)' => '1', 'Permisos sin goce (días)' => '1', 'Permisos con goce (días)' => '0', 'Descansos trabajados' => '1', 'Festivos trabajados' => '0'])
        ->and($row['Horas trabajadas'])->toBe('21:30'); // 09:00 + 08:30 + 04:00

    $requests = $builder->build($admin, 'vacaciones-permisos', weekFilters(['empleado' => $w['worker']->id]));
    expect($requests->rows)->toHaveCount(2)
        ->and(repRow($requests, ['Tipo' => 'Vacaciones'])['Estado'])->toBe('Aprobada')
        ->and(repRow($requests, ['Tipo' => 'Permiso: Sin goce de sueldo'])['Duración'])->toBe('09:00 h');
});
