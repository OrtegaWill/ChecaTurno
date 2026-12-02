<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ClockController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DeviceActivationController;
use App\Http\Controllers\Employee;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\RequestReviewController;
use App\Http\Controllers\Supervisor;
use App\Http\Controllers\Team;
use App\Http\Controllers\VacationCalendarController;
use App\Http\Middleware\EnsureAuthorizedDevice;
use App\Support\Reports\ReportCatalog;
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

// Reloj checador (SPEC-04): solo navegadores con la credencial de una computadora activa.
// La activación es pública: el código de un solo uso es la autorización (RF-DEV-03).
Route::get('/reloj/activar', [DeviceActivationController::class, 'show'])->name('clock.activate');
Route::post('/reloj/activar', [DeviceActivationController::class, 'store'])->name('clock.activate.store');
Route::middleware([EnsureAuthorizedDevice::class, 'throttle:120,1'])->group(function (): void {
    Route::get('/reloj', [ClockController::class, 'show'])->name('clock.show');
    Route::get('/reloj/encabezado', [ClockController::class, 'header'])->name('clock.header');
    Route::get('/reloj/hora', [ClockController::class, 'time'])->name('clock.time');
    Route::post('/reloj/registrar', [ClockController::class, 'punch'])->name('clock.punch');
});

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

    // Mis vacaciones y permisos (SPEC-07): el empleado solicita y cancela las suyas.
    Route::prefix('mi')->name('me.')->middleware('can:requests.create')->group(function (): void {
        Route::get('/vacaciones', [Employee\VacationController::class, 'index'])->name('vacations.index');
        Route::post('/vacaciones', [Employee\VacationController::class, 'store'])->name('vacations.store');
        Route::post('/vacaciones/{vacation}/cancelar', [Employee\VacationController::class, 'cancel'])->whereNumber('vacation')->middleware('can:requests.cancel')->name('vacations.cancel');
        Route::get('/permisos', [Employee\PermissionController::class, 'index'])->name('permissions.index');
        Route::post('/permisos', [Employee\PermissionController::class, 'store'])->name('permissions.store');
        Route::post('/permisos/{permission}/cancelar', [Employee\PermissionController::class, 'cancel'])->whereNumber('permission')->middleware('can:requests.cancel')->name('permissions.cancel');
    });

    // Incidencias (SPEC-06 §5): cada rol ve las suyas, las de su equipo o todas (incidents.view).
    Route::prefix('incidencias')->name('incidents.')->middleware('can:incidents.view')->group(function (): void {
        Route::get('/', [IncidentController::class, 'index'])->name('index');
        Route::get('/crear', [IncidentController::class, 'create'])->middleware('can:incidents.create')->name('create');
        Route::post('/', [IncidentController::class, 'store'])->middleware('can:incidents.create')->name('store');
        Route::get('/{incident}', [IncidentController::class, 'show'])->whereNumber('incident')->name('show');
        Route::post('/{incident}/justificar', [IncidentController::class, 'justify'])->whereNumber('incident')->middleware('can:incidents.review')->name('justify');
        Route::post('/{incident}/rechazar', [IncidentController::class, 'reject'])->whereNumber('incident')->middleware('can:incidents.review')->name('reject');
    });

    // Bandeja de solicitudes y calendario de ausencias para quien autoriza (requests.review).
    Route::middleware('can:requests.review')->group(function (): void {
        Route::get('/solicitudes', [RequestReviewController::class, 'index'])->name('requests.index');
        Route::post('/solicitudes/vacaciones/{vacation}/aprobar', [RequestReviewController::class, 'approveVacation'])->whereNumber('vacation')->name('requests.vacations.approve');
        Route::post('/solicitudes/vacaciones/{vacation}/rechazar', [RequestReviewController::class, 'rejectVacation'])->whereNumber('vacation')->name('requests.vacations.reject');
        Route::post('/solicitudes/vacaciones/{vacation}/cancelar', [RequestReviewController::class, 'cancelVacation'])->whereNumber('vacation')->name('requests.vacations.cancel');
        Route::post('/solicitudes/permisos/{permission}/aprobar', [RequestReviewController::class, 'approvePermission'])->whereNumber('permission')->name('requests.permissions.approve');
        Route::post('/solicitudes/permisos/{permission}/rechazar', [RequestReviewController::class, 'rejectPermission'])->whereNumber('permission')->name('requests.permissions.reject');
        Route::get('/calendario-vacaciones', VacationCalendarController::class)->name('vacation-calendar');
    });

    // Correcciones de checadas (SPEC-06 §7): el supervisor propone, el administrador aprueba.
    Route::prefix('correcciones')->name('corrections.')->middleware('can:corrections.propose')->group(function (): void {
        Route::get('/', [CorrectionController::class, 'index'])->name('index');
        Route::post('/buscar', [CorrectionController::class, 'search'])->name('search');
        Route::get('/empleado/{employee}/{date}', [CorrectionController::class, 'day'])->whereNumber('employee')->where('date', '\d{4}-\d{2}-\d{2}')->name('day');
        Route::post('/empleado/{employee}/{date}', [CorrectionController::class, 'store'])->whereNumber('employee')->where('date', '\d{4}-\d{2}-\d{2}')->name('store');
        Route::post('/{correction}/aprobar', [CorrectionController::class, 'approve'])->whereNumber('correction')->middleware('can:corrections.approve')->name('approve');
        Route::post('/{correction}/rechazar', [CorrectionController::class, 'reject'])->whereNumber('correction')->middleware('can:corrections.approve')->name('reject');
    });

    // Reportes (SPEC-08): el alcance y la prenómina salen del permiso del usuario; el empleado ve solo «Mis registros».
    Route::get('/mi/registros', [ReportController::class, 'mine'])->middleware('can:self.view')->name('me.records');
    Route::prefix('reportes')->name('reports.')->middleware('can:reports.view')->group(function (): void {
        $keys = implode('|', array_keys(ReportCatalog::all()));
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/{key}', [ReportController::class, 'show'])->where('key', $keys)->name('show');
        Route::post('/{key}/exportar', [ReportController::class, 'export'])->where('key', $keys)->middleware('can:reports.export')->name('export');
    });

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

        Route::middleware('can:devices.manage')->prefix('computadoras')->name('devices.')->group(function (): void {
            Route::get('/', [Admin\DeviceController::class, 'index'])->name('index');
            Route::post('/', [Admin\DeviceController::class, 'store'])->name('store');
            Route::get('/{device}', [Admin\DeviceController::class, 'show'])->whereNumber('device')->name('show');
            Route::post('/{device}/codigo', [Admin\DeviceController::class, 'newCode'])->whereNumber('device')->name('code');
            Route::post('/{device}/desactivar', [Admin\DeviceController::class, 'disable'])->whereNumber('device')->name('disable');
            Route::post('/{device}/reactivar', [Admin\DeviceController::class, 'enable'])->whereNumber('device')->name('enable');
            Route::post('/revision', [Admin\DeviceController::class, 'review'])->name('review');
            Route::post('/{device}/confirmar-red', [Admin\DeviceController::class, 'confirmNetwork'])->whereNumber('device')->name('network');
            Route::post('/{device}/revocar', [Admin\DeviceController::class, 'revoke'])->whereNumber('device')->name('revoke');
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

        Route::middleware('can:balances.manage')->group(function (): void {
            Route::get('/saldos-vacaciones', [Admin\VacationBalanceController::class, 'index'])->name('balances.index');
            Route::get('/saldos-vacaciones/{employee}', [Admin\VacationBalanceController::class, 'show'])->whereNumber('employee')->name('balances.show');
            Route::post('/saldos-vacaciones/{employee}', [Admin\VacationBalanceController::class, 'adjust'])->whereNumber('employee')->name('balances.adjust');
        });

        Route::middleware('can:audit.view')->group(function (): void {
            Route::get('/auditoria', [Admin\AuditLogController::class, 'index'])->name('audit.index');
            Route::get('/eventos-seguridad', [Admin\SecurityEventController::class, 'index'])->name('security-events.index');
        });
    });
});
