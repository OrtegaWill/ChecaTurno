<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;

function adminActing(?User $admin = null): User
{
    $admin ??= User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth_role_id' => $admin->role_id]);

    return $admin;
}

it('el administrador crea usuarios y queda en auditoría sin contraseña', function () {
    adminActing();

    $this->post(route('admin.users.store'), [
        'name' => 'Laura Sup', 'email' => 'laura@example.com', 'role' => 'SUPERVISOR',
        'password' => 'clave-muy-segura-1', 'password_confirmation' => 'clave-muy-segura-1',
    ])->assertRedirect(route('admin.users.index'));

    $user = User::where('email', 'laura@example.com')->firstOrFail();
    expect($user->roleName()->value)->toBe('SUPERVISOR');

    $log = AuditLog::where('action', 'user.created')->firstOrFail();
    expect($log->entity_id)->toBe($user->id)
        ->and(json_encode($log->toArray()))->not->toContain('clave-muy-segura-1');
});

it('CA-ROL-04 no se puede desactivar ni degradar al único administrador activo', function () {
    $admin = adminActing();

    $this->put(route('admin.users.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'ADMIN', 'is_active' => 0])
        ->assertSessionHasErrors('is_active');
    $this->put(route('admin.users.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'EMPLOYEE', 'is_active' => 1])
        ->assertSessionHasErrors('is_active');

    expect($admin->fresh())->is_active->toBeTrue()->and($admin->fresh()->roleName()->value)->toBe('ADMIN');
});

it('RN-ROL-04 con dos administradores sí se puede degradar a uno', function () {
    $admin = adminActing();
    $other = User::factory()->admin()->create();

    $this->put(route('admin.users.update', $other), ['name' => $other->name, 'email' => $other->email, 'role' => 'EMPLOYEE', 'is_active' => 1])
        ->assertRedirect(route('admin.users.index'));

    expect($other->fresh()->roleName()->value)->toBe('EMPLOYEE');
    $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
    expect($log->old_values['role'])->toBe('ADMIN')->and($log->new_values['role'])->toBe('EMPLOYEE');
});

it('RN-ROL-05 cambiar el rol o desactivar a un usuario queda en auditoría', function () {
    adminActing();
    $emp = User::factory()->employee()->create();

    $this->put(route('admin.users.update', $emp), ['name' => $emp->name, 'email' => $emp->email, 'role' => 'EMPLOYEE', 'is_active' => 0]);

    expect(AuditLog::where('action', 'user.updated')->where('entity_id', $emp->id)->exists())->toBeTrue();
});

it('CA-AUT-05 no existe ninguna ruta para editar o borrar auditoría', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => str_contains($r->uri(), 'auditoria') || str_contains($r->uri(), 'eventos-seguridad'));

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect($route->methods())->each->toBeIn(['GET', 'HEAD']);
    }
});

it('la auditoría se puede consultar y filtrar', function () {
    $admin = adminActing();
    $this->post(route('admin.users.store'), ['name' => 'Z', 'email' => 'z@example.com', 'role' => 'EMPLOYEE', 'password' => 'clave-muy-segura-1', 'password_confirmation' => 'clave-muy-segura-1']);

    $this->get(route('admin.audit.index', ['action' => 'user.']))->assertOk()->assertSee('user.created');
    $this->get(route('admin.audit.index', ['action' => 'nada.']))->assertOk()->assertDontSee('user.created');
    $this->get(route('admin.security-events.index'))->assertOk();
});
