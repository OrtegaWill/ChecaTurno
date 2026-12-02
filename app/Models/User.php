<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role_id', 'employee_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function roleName(): RoleName
    {
        return RoleName::from($this->role->name);
    }

    public function hasRole(RoleName ...$roles): bool
    {
        return in_array($this->roleName(), $roles, true);
    }

    /** Alcance del permiso para este usuario ('all', 'team', 'own') o null si no lo tiene. */
    public function permissionScope(string $permission): ?string
    {
        // Los nombres llevan punto ('users.manage'): no se pueden consultar con config('permissions.x.y').
        /** @var array<string, string> $grants */
        $grants = config('permissions')[$permission] ?? [];

        return $grants[$this->roleName()->value] ?? null;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && $this->permissionScope($permission) !== null;
    }
}
