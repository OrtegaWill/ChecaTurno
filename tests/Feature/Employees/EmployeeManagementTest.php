<?php

declare(strict_types=1);

use App\Enums\EmployeeStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\PunchHistory;
use Illuminate\Support\Facades\Hash;

function employeePayload(array $overrides = []): array
{
    return array_merge([
        'employee_code' => '12', 'first_name' => 'Ana', 'last_name' => 'López', 'second_last_name' => 'Ruiz',
        'hire_date' => '2026-03-01', 'status' => 'ACTIVE',
    ], $overrides);
}

function supervisorEmployee(string $code = '900'): Employee
{
    $employee = Employee::factory()->create(['employee_code' => $code]);
    User::factory()->supervisor()->create(['employee_id' => $employee->id]);

    return $employee;
}

it('CA-EMP-01 el administrador registra un empleado y recibe su NIP una sola vez', function () {
    signIn(User::factory()->admin()->create());

    $response = $this->post(route('admin.employees.store'), employeePayload(['employee_code' => '0012']))
        ->assertSessionHasNoErrors();

    $employee = Employee::firstOrFail();
    expect($employee->employee_code)->toBe('12')
        ->and($employee->nip_must_change)->toBeTrue()
        ->and($employee->status)->toBe(EmployeeStatus::Active);

    $nip = session('nip_once');
    expect($nip)->toMatch('/^\d{6}$/')->and(Hash::check($nip, $employee->nip_hash))->toBeTrue();

    $this->followRedirects($response)->assertSee($nip);
    $this->get(route('admin.employees.show', $employee))->assertDontSee($nip); // RN-NIP-02: solo una vez
});

it('RN-EMP-01 la auditoría del empleado nunca contiene el NIP ni su hash', function () {
    signIn(User::factory()->admin()->create());
    $this->post(route('admin.employees.store'), employeePayload());
    $nip = session('nip_once');
    $employee = Employee::firstOrFail();

    $json = json_encode(AuditLog::all()->toArray());
    expect($json)->not->toContain($nip)->not->toContain($employee->nip_hash)
        ->and(AuditLog::where('action', 'employee.created')->exists())->toBeTrue();
});

it('valida el número de empleado: 1 a 6 dígitos, sin ceros solos y único', function (string $code, bool $valid) {
    signIn(User::factory()->admin()->create());
    Employee::factory()->create(['employee_code' => '7']);

    $response = $this->post(route('admin.employees.store'), employeePayload(['employee_code' => $code]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('employee_code');
})->with([
    'válido' => ['123456', true], 'con ceros a la izquierda' => ['000045', true],
    'siete dígitos' => ['1234567', false], 'letras' => ['12a', false], 'solo ceros' => ['000', false],
    'duplicado normalizado' => ['0007', false], 'vacío' => ['', false],
]);

it('sugiere el siguiente número disponible', function () {
    signIn(User::factory()->admin()->create());
    Employee::factory()->create(['employee_code' => '41']);

    $this->get(route('admin.employees.create'))->assertOk()->assertSee('value="42"', false);
});

it('CA-EMP-02 con checadas no se cambia el número ni se elimina al empleado', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create(['employee_code' => '5']);

    // La tabla de checadas llega en la Fase 5: se sustituye la consulta (un CREATE TABLE rompe la transacción de prueba en MySQL).
    app()->instance(PunchHistory::class, new class extends PunchHistory
    {
        public function exists(Employee $employee): bool
        {
            return true;
        }
    });

    $this->put(route('admin.employees.update', $employee), employeePayload(['employee_code' => '6']))->assertSessionHasErrors('employee_code');
    $this->delete(route('admin.employees.destroy', $employee))->assertSessionHasErrors('employee');

    expect($employee->fresh()->employee_code)->toBe('5');
});

it('RF-EMP-02 solo se elimina una ficha sin historial', function () {
    signIn(User::factory()->admin()->create());
    $empty = Employee::factory()->create();

    $this->delete(route('admin.employees.destroy', $empty))->assertRedirect(route('admin.employees.index'));
    expect(Employee::count())->toBe(0);
});

it('RF-EMP-03 crea la cuenta de acceso junto con el empleado', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.employees.store'), employeePayload([
        'create_account' => 1, 'account_email' => 'ana@example.com', 'account_role' => 'EMPLOYEE',
        'account_password' => 'clave-muy-segura-1', 'account_password_confirmation' => 'clave-muy-segura-1',
    ]))->assertSessionHasNoErrors();

    $user = User::where('email', 'ana@example.com')->firstOrFail();
    expect($user->employee_id)->toBe(Employee::firstOrFail()->id)->and($user->roleName()->value)->toBe('EMPLOYEE');
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('clave-muy-segura-1');
});

it('no se puede crear una cuenta con el rol Administrador desde la ficha', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.employees.store'), employeePayload([
        'create_account' => 1, 'account_email' => 'x@example.com', 'account_role' => 'ADMIN',
        'account_password' => 'clave-muy-segura-1', 'account_password_confirmation' => 'clave-muy-segura-1',
    ]))->assertSessionHasErrors('account_role');
});

it('la baja exige fecha, cierra el horario y desactiva el acceso; reactivar es explícito (RF-EMP-05)', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create();
    $user = User::factory()->employee()->create(['employee_id' => $employee->id]);

    $this->put(route('admin.employees.update', $employee), employeePayload(['employee_code' => $employee->employee_code, 'status' => 'TERMINATED']))
        ->assertSessionHasErrors('termination_date');

    $this->put(route('admin.employees.update', $employee), employeePayload(['employee_code' => $employee->employee_code, 'status' => 'TERMINATED', 'termination_date' => '2026-09-30']))
        ->assertSessionHasNoErrors();
    expect($employee->fresh()->status)->toBe(EmployeeStatus::Terminated)->and($user->fresh()->is_active)->toBeFalse();
    expect(AuditLog::where('action', 'employee.status_changed')->count())->toBe(1);

    $this->put(route('admin.employees.update', $employee), employeePayload(['employee_code' => $employee->employee_code, 'status' => 'ACTIVE']));
    expect($employee->fresh())->status->toBe(EmployeeStatus::Active)->termination_date->toBeNull()
        ->and($user->fresh()->is_active)->toBeTrue();
});

it('el supervisor debe ser un empleado activo con rol Supervisor, no uno mismo ni formar ciclos', function () {
    signIn(User::factory()->admin()->create());
    $boss = supervisorEmployee('900');
    $plain = Employee::factory()->create();
    $worker = Employee::factory()->create();

    $post = fn (Employee $e, ?int $supervisor) => $this->put(route('admin.employees.update', $e),
        employeePayload(['employee_code' => $e->employee_code, 'supervisor_id' => $supervisor]));

    $post($worker, $plain->id)->assertSessionHasErrors('supervisor_id');   // sin rol Supervisor
    $post($boss, $boss->id)->assertSessionHasErrors('supervisor_id');      // él mismo
    $post($worker, $boss->id)->assertSessionHasNoErrors();
    expect($worker->fresh()->supervisor_id)->toBe($boss->id);

    $boss2 = supervisorEmployee('901');
    $post($boss2, $boss->id)->assertSessionHasNoErrors();                  // 901 -> 900
    $post($boss, $boss2->id)->assertSessionHasErrors('supervisor_id');     // 900 -> 901 -> 900 sería ciclo
});

it('RF-EMP-04 el listado se busca por número o nombre y se filtra por estado, departamento y supervisor', function () {
    signIn(User::factory()->admin()->create());
    $dept = Department::create(['name' => 'Ventas']);
    $boss = supervisorEmployee('900');
    Employee::factory()->create(['employee_code' => '10', 'first_name' => 'Zoila', 'last_name' => 'Pérez', 'department_id' => $dept->id, 'supervisor_id' => $boss->id]);
    Employee::factory()->create(['employee_code' => '11', 'first_name' => 'Mario', 'last_name' => 'Gómez']);
    Employee::factory()->status(EmployeeStatus::Terminated)->create(['employee_code' => '12', 'first_name' => 'Baja', 'last_name' => 'Antigua']);

    $this->get(route('admin.employees.index', ['q' => '10']))->assertSee('Zoila')->assertDontSee('Mario');
    $this->get(route('admin.employees.index', ['q' => 'gómez']))->assertSee('Mario')->assertDontSee('Zoila');
    $this->get(route('admin.employees.index', ['department_id' => $dept->id]))->assertSee('Zoila')->assertDontSee('Mario');
    $this->get(route('admin.employees.index', ['supervisor_id' => $boss->id]))->assertSee('Zoila')->assertDontSee('Mario');
    $this->get(route('admin.employees.index', ['status' => 'TERMINATED']))->assertSee('Antigua')->assertDontSee('Zoila');
});

it('un empleado y un supervisor no pueden usar las rutas administrativas de empleados', function () {
    $employee = Employee::factory()->create();
    foreach (['employee', 'supervisor'] as $role) {
        signIn(User::factory()->{$role}()->create());
        $this->get(route('admin.employees.index'))->assertForbidden();
        $this->post(route('admin.employees.store'), employeePayload())->assertForbidden();
        $this->put(route('admin.employees.update', $employee), employeePayload())->assertForbidden();
        $this->post(route('admin.employees.nip.reset', $employee))->assertForbidden();
    }
    expect(Employee::count())->toBe(1);
});

it('RF-HOR-04 el panel avisa de empleados activos sin horario', function () {
    signIn(User::factory()->admin()->create());
    Employee::factory()->create();

    $this->get(route('admin.dashboard'))->assertSee('Sin horario asignado: 1 empleado');
});
