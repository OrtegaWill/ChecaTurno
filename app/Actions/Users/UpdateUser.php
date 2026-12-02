<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia datos, rol y estado de un usuario.
 * RN-ROL-04: siempre queda al menos un administrador activo. RN-ROL-05: el cambio queda en auditoría y
 * las sesiones abiertas se cierran en su siguiente solicitud (EnsureSessionIsValid).
 */
final class UpdateUser
{
    /** @param  array{name: string, email: string, role: string, is_active: bool}  $data */
    public function handle(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            // Bloquea a los administradores activos para que dos cambios simultáneos no dejen el sistema sin ninguno.
            $activeAdminIds = User::query()
                ->whereHas('role', fn ($q) => $q->where('name', RoleName::Admin->value))
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id');

            $user = User::query()->with('role')->lockForUpdate()->findOrFail($user->id);
            $newRole = Role::where('name', $data['role'])->firstOrFail();

            $wasActiveAdmin = $activeAdminIds->contains($user->id);
            $staysActiveAdmin = $newRole->name === RoleName::Admin->value && $data['is_active'];

            if ($wasActiveAdmin && ! $staysActiveAdmin && $activeAdminIds->count() <= 1) {
                throw ValidationException::withMessages([
                    'is_active' => 'No se puede desactivar ni cambiar de rol al único administrador activo.',
                ]);
            }

            $old = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->name, 'is_active' => $user->is_active];

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role_id' => $newRole->id,
                'is_active' => $data['is_active'],
            ])->save();

            $new = ['name' => $user->name, 'email' => $user->email, 'role' => $newRole->name, 'is_active' => $user->is_active];

            if ($old !== $new) {
                Audit::record($old['role'] !== $new['role'] ? 'user.role_changed' : 'user.updated', $user, $old, $new);
            }

            return $user;
        });
    }
}
