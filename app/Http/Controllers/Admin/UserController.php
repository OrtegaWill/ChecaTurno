<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Users\UpdateUser;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Gestión de usuarios y roles (permiso users.manage). */
final class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', ['users' => User::with('role')->orderBy('name')->paginate(25)]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['roles' => RoleName::cases()]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $role = Role::where('name', $request->validated('role'))->firstOrFail();
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
                'role_id' => $role->id,
                'is_active' => true,
            ]);

            Audit::record('user.created', $user, null, ['name' => $user->name, 'email' => $user->email, 'role' => $role->name]);
        });

        return redirect()->route('admin.users.index')->with('status', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['user' => $user->load('role'), 'roles' => RoleName::cases()]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $action): RedirectResponse
    {
        $action->handle($user, $request->validated() + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('admin.users.index')->with('status', 'Usuario actualizado.');
    }
}
