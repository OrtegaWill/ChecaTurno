<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** RF-AUT-04: el primer administrador se crea aquí; no hay credenciales por defecto. */
final class CreateAdmin extends Command
{
    protected $signature = 'checaturno:create-admin {--name= : Nombre completo} {--email= : Correo de acceso} {--password= : Contraseña (se pedirá si se omite)}';

    protected $description = 'Crea un usuario administrador';

    public function handle(): int
    {
        $name = $this->option('name') ?: text('Nombre completo', required: true);
        $email = $this->option('email') ?: text('Correo electrónico', required: true);
        $pass = $this->option('password') ?: password('Contraseña (mínimo 10 caracteres)', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $pass],
            [
                'name' => ['required', 'string', 'max:150'],
                'email' => ['required', 'email', 'max:150', 'unique:users,email'],
                'password' => ['required', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $pass): void {
            $role = Role::firstOrCreate(
                ['name' => RoleName::Admin->value],
                ['description' => RoleName::Admin->description()],
            );
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $pass, 'role_id' => $role->id, 'is_active' => true]);
            Audit::record('user.created', $user, null, ['name' => $name, 'email' => $email, 'role' => $role->name], 'Creado con checaturno:create-admin');
        });

        $this->info('Administrador creado.');

        return self::SUCCESS;
    }
}
