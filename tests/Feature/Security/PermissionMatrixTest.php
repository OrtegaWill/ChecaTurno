<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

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
