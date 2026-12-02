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

/*
 * SPEC-01 §2. La matriz esperada se escribe aquí a mano, independiente de config/permissions.php,
 * para detectar cualquier cambio accidental (RN-ROL-07, CA-ROL-06).
 * Orden: permiso => [Administrador, Supervisor, Empleado]; true = permitido (en cualquier alcance).
 */
const EXPECTED_MATRIX = [
    'account.manage' => [true, true, true],
    'dashboard.admin' => [true, false, false],
    'dashboard.team' => [true, true, false],
    'self.view' => [true, true, true],
    'requests.create' => [true, true, true],
    'requests.cancel' => [true, true, true],
    'requests.review' => [true, true, false],
    'employees.view' => [true, true, false],
    'employees.manage' => [true, false, false],
    'catalogs.manage' => [true, false, false],
    'schedules.manage' => [true, false, false],
    'holidays.manage' => [true, false, false],
    'settings.manage' => [true, false, false],
    'balances.manage' => [true, false, false],
    'incidents.view' => [true, true, true],
    'incidents.review' => [true, true, false],
    'incidents.create' => [true, true, false],
    'corrections.propose' => [true, true, false],
    'corrections.approve' => [true, false, false],
    'reports.view' => [true, true, false],
    'reports.export' => [true, true, false],
    'payroll.export' => [true, false, false],
    'devices.manage' => [true, false, false],
    'audit.view' => [true, false, false],
    'users.manage' => [true, false, false],
];

function userWithRole(int $index): User
{
    return match ($index) {
        0 => User::factory()->admin()->create(),
        1 => User::factory()->supervisor()->create(),
        2 => User::factory()->employee()->create(),
    };
}
