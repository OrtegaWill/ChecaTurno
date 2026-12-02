<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Position;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Departamentos y puestos (SPEC-03 §3, RF-CAT-01, permiso catalogs.manage). El tipo llega por la ruta. */
final class CatalogController extends Controller
{
    /** @var array<string, array{model: class-string<Model>, singular: string, plural: string, audit: string, table: string}> */
    private const TYPES = [
        'departamentos' => ['model' => Department::class, 'singular' => 'departamento', 'plural' => 'Departamentos', 'audit' => 'department', 'table' => 'departments'],
        'puestos' => ['model' => Position::class, 'singular' => 'puesto', 'plural' => 'Puestos', 'audit' => 'position', 'table' => 'positions'],
    ];

    public function index(string $type): View
    {
        $cfg = $this->config($type);

        return view('admin.catalogs.index', [
            'type' => $type,
            'cfg' => $cfg,
            'items' => $cfg['model']::withCount('employees')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $cfg = $this->config($type);
        $data = $this->validated($request, $cfg);

        DB::transaction(function () use ($cfg, $data): void {
            $item = $cfg['model']::create($data + ['is_active' => true]);
            Audit::record("{$cfg['audit']}.created", $item, null, $data);
        });

        return redirect()->route('admin.catalogs.index', $type)->with('status', ucfirst($cfg['singular']).' creado.');
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $cfg = $this->config($type);
        $item = $cfg['model']::findOrFail($id);
        $data = $this->validated($request, $cfg, $item->getKey()) + ['is_active' => $request->boolean('is_active')];

        DB::transaction(function () use ($cfg, $item, $data): void {
            $old = $item->only(['name', 'description', 'is_active']);
            $item->update($data);
            Audit::record("{$cfg['audit']}.updated", $item, $old, $item->only(['name', 'description', 'is_active']));
        });

        return redirect()->route('admin.catalogs.index', $type)->with('status', ucfirst($cfg['singular']).' actualizado.');
    }

    /** RF-CAT-01: no se borra un registro con empleados asociados; se desactiva. */
    public function destroy(string $type, int $id): RedirectResponse
    {
        $cfg = $this->config($type);
        $item = $cfg['model']::withCount('employees')->findOrFail($id);

        $used = (int) $item->getAttribute('employees_count');

        if ($used > 0) {
            throw ValidationException::withMessages(['name' => "No se puede eliminar: tiene {$used} empleado(s) asociado(s). Desactívalo."]);
        }

        DB::transaction(function () use ($cfg, $item): void {
            Audit::record("{$cfg['audit']}.deleted", $item, ['name' => $item->getAttribute('name')]);
            $item->delete();
        });

        return redirect()->route('admin.catalogs.index', $type)->with('status', ucfirst($cfg['singular']).' eliminado.');
    }

    /** @return array{model: class-string<Model>, singular: string, plural: string, audit: string, table: string} */
    private function config(string $type): array
    {
        return self::TYPES[$type] ?? abort(404);
    }

    /**
     * @param  array{table: string}  $cfg
     * @return array{name: string, description: string|null}
     */
    private function validated(Request $request, array $cfg, ?int $ignore = null): array
    {
        /** @var array{name: string, description: string|null} */
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique($cfg['table'], 'name')->ignore($ignore)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
