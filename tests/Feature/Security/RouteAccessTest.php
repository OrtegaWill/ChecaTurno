<?php

declare(strict_types=1);

use App\Models\SecurityEvent;
use App\Models\User;

/** Rutas protegidas por rol: [nombre de ruta, parámetros, [admin, supervisor, empleado] => código esperado]. */
dataset('protected routes', [
    'admin dashboard' => ['admin.dashboard', [], [200, 403, 403]],
    'usuarios' => ['admin.users.index', [], [200, 403, 403]],
    'nuevo usuario' => ['admin.users.create', [], [200, 403, 403]],
    'auditoría' => ['admin.audit.index', [], [200, 403, 403]],
    'eventos de seguridad' => ['admin.security-events.index', [], [200, 403, 403]],
    'panel de equipo' => ['team.dashboard', [], [200, 200, 403]],
    'portal del empleado' => ['me.home', [], [200, 200, 200]],
    'mi cuenta' => ['account.show', [], [200, 200, 200]],
]);

it('CA-ROL-01/06 cada rol accede solo a lo permitido', function (string $route, array $params, array $expected) {
    foreach ([0 => 'admin', 1 => 'supervisor', 2 => 'employee'] as $i => $role) {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)
            ->withSession(['auth_role_id' => $user->role_id])
            ->get(route($route, $params))
            ->assertStatus($expected[$i]);
    }
})->with('protected routes');

it('un invitado es enviado a iniciar sesión en toda ruta protegida', function (string $route, array $params) {
    $this->get(route($route, $params))->assertRedirect(route('login'));
})->with([
    ['admin.dashboard', []], ['admin.users.index', []], ['admin.audit.index', []],
    ['team.dashboard', []], ['me.home', []], ['account.show', []], ['home', []],
]);

it('CA-ROL-01 un empleado que abre /admin o /equipo recibe 403 y queda un evento de seguridad', function () {
    $employee = User::factory()->employee()->create();

    $this->actingAs($employee)->withSession(['auth_role_id' => $employee->role_id]);

    $this->get('/admin')->assertForbidden();
    $this->get('/equipo')->assertForbidden();

    expect(SecurityEvent::where('event_type', 'ACCESS_DENIED')->where('user_id', $employee->id)->count())->toBe(2);
});

it('un supervisor no puede mutar usuarios por ninguna ruta de /admin', function () {
    $supervisor = User::factory()->supervisor()->create();
    $target = User::factory()->employee()->create();

    $this->actingAs($supervisor)->withSession(['auth_role_id' => $supervisor->role_id]);

    $this->post(route('admin.users.store'), ['name' => 'X', 'email' => 'x@example.com', 'role' => 'ADMIN', 'password' => 'una-clave-larga-1', 'password_confirmation' => 'una-clave-larga-1'])->assertForbidden();
    $this->put(route('admin.users.update', $target), ['name' => 'X', 'email' => 'x@example.com', 'role' => 'ADMIN', 'is_active' => 1])->assertForbidden();

    expect($target->fresh()->roleName()->value)->toBe('EMPLOYEE');
});

it('home envía a cada rol a su inicio', function () {
    foreach (['admin' => 'admin.dashboard', 'supervisor' => 'team.dashboard', 'employee' => 'me.home'] as $role => $route) {
        $user = User::factory()->{$role}()->create();
        $this->actingAs($user)->withSession(['auth_role_id' => $user->role_id])
            ->get('/')->assertRedirect(route($route));
    }
});

it('la navegación solo muestra enlaces permitidos al rol', function () {
    $employee = User::factory()->employee()->create();
    $this->actingAs($employee)->withSession(['auth_role_id' => $employee->role_id])
        ->get(route('me.home'))
        ->assertOk()
        ->assertSee('Mi asistencia')
        ->assertDontSee('Auditoría')
        ->assertDontSee('Usuarios')
        ->assertDontSee('Panel de equipo');

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->withSession(['auth_role_id' => $admin->role_id])
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Auditoría')
        ->assertSee('Usuarios');
});
