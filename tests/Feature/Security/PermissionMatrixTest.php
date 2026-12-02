<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
 * SPEC-01 §2. La matriz esperada se escribe aquí a mano, independiente de config/permissions.php,
 * para detectar cualquier cambio accidental (RN-ROL-07, CA-ROL-06).
 * Orden: permiso => [Administrador, Supervisor, Empleado]; true = permitido (en cualquier alcance).
 */
const EXPECTED_MATRIX = [
    'account.manage' => [true, true, true],
    'dashboard.admin' => [true, false, false],
    'dashboard.team' => [true, true, false],
    'self.view' => [true, true, true],
    'requests.create' => [true, true, true],
    'requests.cancel' => [true, true, true],
    'requests.review' => [true, true, false],
    'employees.view' => [true, true, false],
    'employees.manage' => [true, false, false],
    'catalogs.manage' => [true, false, false],
    'schedules.manage' => [true, false, false],
    'holidays.manage' => [true, false, false],
    'settings.manage' => [true, false, false],
    'balances.manage' => [true, false, false],
    'incidents.view' => [true, true, true],
    'incidents.review' => [true, true, false],
    'incidents.create' => [true, true, false],
    'corrections.propose' => [true, true, false],
    'corrections.approve' => [true, false, false],
    'reports.view' => [true, true, false],
    'reports.export' => [true, true, false],
    'payroll.export' => [true, false, false],
    'devices.manage' => [true, false, false],
    'audit.view' => [true, false, false],
    'users.manage' => [true, false, false],
];

dataset('roles', ['admin' => 0, 'supervisor' => 1, 'employee' => 2]);

function userWithRole(int $index): User
{
    return match ($index) {
        0 => User::factory()->admin()->create(),
        1 => User::factory()->supervisor()->create(),
        2 => User::factory()->employee()->create(),
    };
}

it('RN-ROL-07 config/permissions.php define exactamente los permisos de la matriz', function () {
    expect(array_keys(config('permissions')))->toEqualCanonicalizing(array_keys(EXPECTED_MATRIX));
});

it('CA-ROL-06 el Gate coincide con la matriz de SPEC-01 para cada rol y permiso', function (int $roleIndex) {
    $user = userWithRole($roleIndex);

    foreach (EXPECTED_MATRIX as $permission => $allowed) {
        expect(Gate::forUser($user)->allows($permission))
            ->toBe($allowed[$roleIndex], "{$permission} para el rol #{$roleIndex}");
    }
})->with('roles');

it('RN-ROL-06 un usuario inactivo no tiene ningún permiso', function () {
    $user = User::factory()->admin()->inactive()->create();

    foreach (array_keys(EXPECTED_MATRIX) as $permission) {
        expect(Gate::forUser($user)->allows($permission))->toBeFalse();
    }
});

it('RN-ROL-02 el supervisor solo tiene alcance de equipo y el empleado solo el propio', function () {
    $supervisor = User::factory()->supervisor()->create();
    $employee = User::factory()->employee()->create();

    expect($supervisor->permissionScope('requests.review'))->toBe('team')
        ->and($supervisor->permissionScope('reports.export'))->toBe('team')
        ->and($supervisor->permissionScope('payroll.export'))->toBeNull()
        ->and($employee->permissionScope('incidents.view'))->toBe('own');
});
