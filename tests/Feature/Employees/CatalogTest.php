<?php

declare(strict_types=1);

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;

it('RF-CAT-01 crea, edita, desactiva y lista departamentos y puestos', function (string $type, string $model) {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.catalogs.store', $type), ['name' => 'Cocina', 'description' => 'Área'])->assertRedirect();
    $item = $model::firstOrFail();
    $this->post(route('admin.catalogs.store', $type), ['name' => 'Cocina'])->assertSessionHasErrors('name'); // único

    $this->put(route('admin.catalogs.update', [$type, $item->id]), ['name' => 'Cocina fría', 'is_active' => 0])->assertRedirect();
    expect($item->fresh())->name->toBe('Cocina fría')->is_active->toBeFalse();
    $this->get(route('admin.catalogs.index', $type))->assertOk()->assertSee('Cocina fría');
})->with([['departamentos', Department::class], ['puestos', Position::class]]);

it('RF-CAT-01 no se elimina un departamento o puesto con empleados', function () {
    signIn(User::factory()->admin()->create());
    $dept = Department::create(['name' => 'Ventas']);
    $pos = Position::create(['name' => 'Cajero']);
    Employee::factory()->create(['department_id' => $dept->id, 'position_id' => $pos->id]);

    $this->delete(route('admin.catalogs.destroy', ['departamentos', $dept->id]))->assertSessionHasErrors('name');
    $this->delete(route('admin.catalogs.destroy', ['puestos', $pos->id]))->assertSessionHasErrors('name');
    expect(Department::count())->toBe(1)->and(Position::count())->toBe(1);

    $empty = Department::create(['name' => 'Vacío']);
    $this->delete(route('admin.catalogs.destroy', ['departamentos', $empty->id]))->assertRedirect();
    expect(Department::count())->toBe(1);
});

it('un catálogo inactivo no se puede asignar a un empleado nuevo', function () {
    signIn(User::factory()->admin()->create());
    $dept = Department::create(['name' => 'Cerrado', 'is_active' => false]);

    $this->post(route('admin.employees.store'), employeePayload(['department_id' => $dept->id]))->assertSessionHasErrors('department_id');
});

it('un tipo de catálogo desconocido responde 404 y los demás roles 403', function () {
    signIn(User::factory()->admin()->create());
    $this->get('/admin/catalogos/otros')->assertNotFound();

    signIn(User::factory()->supervisor()->create());
    $this->get(route('admin.catalogs.index', 'puestos'))->assertForbidden();
});
