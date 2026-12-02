<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password-de-prueba'),
            'remember_token' => str()->random(10),
            'is_active' => true,
            'role_id' => fn () => $this->roleId(RoleName::Employee),
        ];
    }

    public function role(RoleName $role): static
    {
        return $this->state(fn () => ['role_id' => $this->roleId($role)]);
    }

    public function admin(): static
    {
        return $this->role(RoleName::Admin);
    }

    public function supervisor(): static
    {
        return $this->role(RoleName::Supervisor);
    }

    public function employee(): static
    {
        return $this->role(RoleName::Employee);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    private function roleId(RoleName $role): int
    {
        return Role::firstOrCreate(
            ['name' => $role->value],
            ['description' => $role->description()],
        )->id;
    }
}
