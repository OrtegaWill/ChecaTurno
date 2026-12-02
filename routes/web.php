<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Employee;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Supervisor;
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

        Route::middleware('can:audit.view')->group(function (): void {
            Route::get('/auditoria', [Admin\AuditLogController::class, 'index'])->name('audit.index');
            Route::get('/eventos-seguridad', [Admin\SecurityEventController::class, 'index'])->name('security-events.index');
        });
    });
});
