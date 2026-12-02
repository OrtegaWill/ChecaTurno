<?php

declare(strict_types=1);

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Models\User;
use App\Support\DeviceCredential;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

/** Crea un equipo ACTIVE y hace que el navegador de la prueba presente su cookie (SPEC-04). */
function authorizeThisBrowser(string $name = 'Recepción'): AuthorizedDevice
{
    $token = DeviceCredential::newToken();
    $device = AuthorizedDevice::create([
        'device_uuid' => (string) Str::uuid(), 'name' => $name,
        'token_hash' => DeviceCredential::hash($token), 'status' => DeviceStatus::Active,
        'activated_at' => now(), 'created_by_user_id' => User::factory()->admin()->create()->id,
    ]);
    test()->withUnencryptedCookie(DeviceCredential::COOKIE, $token);

    return $device;
}
