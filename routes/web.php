<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ClockController;
use App\Http\Controllers\Employee;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Supervisor;
use App\Http\Controllers\Team;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

// Autenticación (SPEC-02). Rutas en la raíz: /entrar.
Route::middleware('guest')->group(function (): void {
    Route::get('/entrar', [LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [LoginController::class, 'store']);
    Route::get('/olvide-mi-contrasena', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/olvide-mi-contrasena', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/restablecer-contrasena/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/restablecer-contrasena', [PasswordResetController::class, 'update'])->name('password.update');
});

// Reloj checador: encabezado con empresa y ubicación configurables (la captura llega en la Fase 5;
// la restricción por equipo autorizado, en la Fase 4).
Route::get('/reloj', [ClockController::class, 'show'])->name('clock.show');
Route::get('/reloj/encabezado', [ClockController::class, 'header'])->name('clock.header')->middleware('throttle:60,1');

Route::middleware(['auth', AuthenticateSession::class])->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/salir', [LoginController::class, 'destroy'])->name('logout');

    // Mi cuenta: todos los roles (account.manage).
    Route::middleware('can:account.manage')->group(function (): void {
        Route::get('/mi/cuenta', [AccountController::class, 'show'])->name('account.show');
        Route::put('/mi/cuenta/contrasena', [AccountController::class, 'updatePassword'])->name('account.password');
    });

    // Portal del empleado (/mi): funciones personales.
    Route::get('/mi', Employee\HomeController::class)->middleware('can:self.view')->name('me.home');

    // Panel del supervisor (/equipo).
    Route::prefix('equipo')->name('team.')->middleware('can:dashboard.team')->group(function (): void {
        Route::get('/', Supervisor\DashboardController::class)->name('dashboard');
        Route::middleware('can:employees.view')->group(function (): void {
            Route::get('/empleados', [Team\EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/empleados/{employee}', [Team\EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
        });
    });

    // Panel administrativo (/admin).
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/', Admin\DashboardController::class)->middleware('can:dashboard.admin')->name('dashboard');

        Route::middleware('can:users.manage')->group(function (): void {
            Route::get('/usuarios', [Admin\UserController::class, 'index'])->name('users.index');
            Route::get('/usuarios/crear', [Admin\UserController::class, 'create'])->name('users.create');
            Route::post('/usuarios', [Admin\UserController::class, 'store'])->name('users.store');
            Route::get('/usuarios/{user}/editar', [Admin\UserController::class, 'edit'])->name('users.edit');
            Route::put('/usuarios/{user}', [Admin\UserController::class, 'update'])->name('users.update');
        });

        Route::middleware('can:employees.manage')->group(function (): void {
            Route::get('/empleados', [Admin\EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/empleados/crear', [Admin\EmployeeController::class, 'create'])->name('employees.create');
            Route::post('/empleados', [Admin\EmployeeController::class, 'store'])->name('employees.store');
            Route::get('/empleados/{employee}', [Admin\EmployeeController::class, 'show'])->name('employees.show');
            Route::get('/empleados/{employee}/editar', [Admin\EmployeeController::class, 'edit'])->name('employees.edit');
            Route::put('/empleados/{employee}', [Admin\EmployeeController::class, 'update'])->name('employees.update');
            Route::delete('/empleados/{employee}', [Admin\EmployeeController::class, 'destroy'])->name('employees.destroy');
            Route::post('/empleados/{employee}/nip', [Admin\EmployeeController::class, 'resetNip'])->name('employees.nip.reset');
            Route::post('/empleados/{employee}/nip/desbloquear', [Admin\EmployeeController::class, 'unlockNip'])->name('employees.nip.unlock');
        });

        Route::middleware('can:catalogs.manage')->prefix('catalogos/{type}')->whereIn('type', ['departamentos', 'puestos'])->name('catalogs.')->group(function (): void {
            Route::get('/', [Admin\CatalogController::class, 'index'])->name('index');
            Route::post('/', [Admin\CatalogController::class, 'store'])->name('store');
            Route::put('/{id}', [Admin\CatalogController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/{id}', [Admin\CatalogController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });

        Route::middleware('can:schedules.manage')->group(function (): void {
            Route::get('/horarios', [Admin\ScheduleController::class, 'index'])->name('schedules.index');
            Route::get('/horarios/crear', [Admin\ScheduleController::class, 'create'])->name('schedules.create');
            Route::post('/horarios', [Admin\ScheduleController::class, 'store'])->name('schedules.store');
            Route::get('/horarios/{schedule}/editar', [Admin\ScheduleController::class, 'edit'])->name('schedules.edit');
            Route::put('/horarios/{schedule}', [Admin\ScheduleController::class, 'update'])->name('schedules.update');
            Route::post('/horarios/{schedule}/duplicar', [Admin\ScheduleController::class, 'duplicate'])->name('schedules.duplicate');
            Route::post('/empleados/{employee}/horarios', [Admin\AssignmentController::class, 'store'])->name('assignments.store');
            Route::put('/empleados/{employee}/horarios/{assignment}/cerrar', [Admin\AssignmentController::class, 'close'])->name('assignments.close');
        });

        Route::middleware('can:holidays.manage')->group(function (): void {
            Route::get('/festivos', [Admin\HolidayController::class, 'index'])->name('holidays.index');
            Route::post('/festivos', [Admin\HolidayController::class, 'store'])->name('holidays.store');
            Route::post('/festivos/sembrar', [Admin\HolidayController::class, 'seed'])->name('holidays.seed');
            Route::put('/festivos/{holiday}', [Admin\HolidayController::class, 'update'])->name('holidays.update');
            Route::delete('/festivos/{holiday}', [Admin\HolidayController::class, 'destroy'])->name('holidays.destroy');
        });

        Route::middleware('can:settings.manage')->group(function (): void {
            Route::get('/configuracion', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/configuracion', [Admin\SettingsController::class, 'update'])->name('settings.update');
        });

        Route::middleware('can:audit.view')->group(function (): void {
            Route::get('/auditoria', [Admin\AuditLogController::class, 'index'])->name('audit.index');
            Route::get('/eventos-seguridad', [Admin\SecurityEventController::class, 'index'])->name('security-events.index');
        });
    });
});
