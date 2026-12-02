<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Employee;
use App\Models\User;
use App\Policies\EmployeePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // RN-ROL-07: un Gate por cada permiso de config/permissions.php.
        foreach (array_keys(config('permissions')) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        Gate::policy(Employee::class, EmployeePolicy::class);

        // RNF-AUT-01: mínimo 10 caracteres y rechazo de contraseñas comprometidas (si hay salida a internet).
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->uncompromised()
            : Password::min(10));
    }
}
