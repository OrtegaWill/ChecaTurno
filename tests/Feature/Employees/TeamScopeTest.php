<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\User;

function supervisorWithTeam(): array
{
    $bossA = Employee::factory()->create(['employee_code' => '800']);
    $userA = User::factory()->supervisor()->create(['employee_id' => $bossA->id]);
    $bossB = Employee::factory()->create(['employee_code' => '801']);
    User::factory()->supervisor()->create(['employee_id' => $bossB->id]);

    $mine = Employee::factory()->create(['first_name' => 'Propia', 'supervisor_id' => $bossA->id]);
    $theirs = Employee::factory()->create(['first_name' => 'Ajena', 'supervisor_id' => $bossB->id]);

    return [$userA, $bossA, $mine, $theirs];
}

it('el supervisor ve solo a su equipo', function () {
    [$user, , $mine, $theirs] = supervisorWithTeam();
    signIn($user);

    $this->get(route('team.employees.index'))->assertOk()->assertSee('Propia')->assertDontSee('Ajena');
    $this->get(route('team.employees.show', $mine->id))->assertOk()->assertSee($mine->employee_code);
    expect(Employee::query()->visibleTo($user)->pluck('id')->all())->toBe([$mine->id]);
});

it('CA-ROL-02 consultar a un empleado de otro supervisor responde 404', function () {
    [$user, , , $theirs] = supervisorWithTeam();
    signIn($user);

    $this->get(route('team.employees.show', $theirs->id))->assertNotFound();
    $this->get(route('team.employees.show', 99999))->assertNotFound();
});

it('un supervisor sin ficha de empleado no ve a nadie', function () {
    Employee::factory()->create(['supervisor_id' => null]);
    $user = User::factory()->supervisor()->create();
    signIn($user);

    $this->get(route('team.employees.index'))->assertOk()->assertDontSee('<td>');
    expect(Employee::query()->visibleTo($user)->count())->toBe(0);
});

it('CA-ROL-03 el supervisor no autoriza lo propio; el administrador sí', function () {
    [$user, $boss, $mine] = supervisorWithTeam();
    $admin = User::factory()->admin()->create();

    expect($user->can('review', $boss))->toBeFalse()   // su propia ficha
        ->and($user->can('review', $mine))->toBeTrue()  // su equipo
        ->and($user->can('review', Employee::factory()->create()))->toBeFalse() // fuera de su equipo
        ->and($admin->can('review', $boss))->toBeTrue();
});

it('el empleado no accede al equipo y el supervisor no edita fichas', function () {
    [$user, , $mine] = supervisorWithTeam();

    signIn(User::factory()->employee()->create());
    $this->get(route('team.employees.index'))->assertForbidden();

    signIn($user);
    $this->put(route('admin.employees.update', $mine), employeePayload())->assertForbidden();
    $this->get(route('admin.employees.show', $mine))->assertForbidden();
});

it('el panel del supervisor cuenta solo a su equipo activo', function () {
    [$user] = supervisorWithTeam();
    signIn($user);

    $this->get(route('team.dashboard'))->assertOk()->assertSee('1 empleado(s) activo(s)')->assertSee('Sin horario asignado: 1 empleado');
});

it('el administrador ve todo el personal por el alcance all', function () {
    supervisorWithTeam();
    $admin = User::factory()->admin()->create();

    expect(Employee::query()->visibleTo($admin)->count())->toBe(4);
});
