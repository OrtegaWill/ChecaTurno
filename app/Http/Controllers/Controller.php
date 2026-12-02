<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\RequestRejected;
use App\Models\Employee;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Ejecuta una acción de negocio: si la rechaza (saldo, traslape, ya resuelta…), vuelve con el motivo en `action`;
     * si procede, vuelve con el mensaje de éxito.
     */
    protected function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (RequestRejected $e) {
            return back()->withInput()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', $success);
    }

    /** La ficha de empleado ligada al usuario; 403 si el usuario (p. ej. un administrador sin ficha) no tiene una. */
    protected function ownEmployee(Request $request): Employee
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, 'Tu usuario no está ligado a una ficha de empleado.');

        return $employee;
    }
}
