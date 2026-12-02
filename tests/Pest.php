<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature')
    ->beforeEach(fn () => $this->seed(RoleSeeder::class));
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Unit');

/** Inicia sesión como el usuario dado con la sesión que espera EnsureSessionIsValid. */
function signIn(User $user): User
{
    test()->actingAs($user)->withSession(['auth_role_id' => $user->role_id]);

    return $user;
}
