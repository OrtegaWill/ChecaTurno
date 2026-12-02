<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Support\Nip;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;

it('RN-NIP-04 rechaza NIP triviales', function (string $nip, bool $trivial) {
    expect(Nip::isTrivial($nip))->toBe($trivial);
})->with([
    ['000000', true], ['111111', true], ['123456', true], ['234567', true], ['654321', true], ['1234', true],
    ['135790', false], ['581937', false], ['4829', false],
]);

it('RN-NIP-01 genera NIP aleatorios de la longitud configurada y nunca triviales', function () {
    foreach ([4, 6, 8] as $length) {
        Settings::set('nip_length', $length);
        for ($i = 0; $i < 50; $i++) {
            $nip = Nip::generate();
            expect($nip)->toMatch('/^\d{'.$length.'}$/')->and(Nip::isTrivial($nip))->toBeFalse();
        }
    }
});

it('CA-EMP-04 restablecer el NIP lo muestra una sola vez y obliga a cambiarlo', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create(['nip_must_change' => false, 'failed_nip_attempts' => 3, 'nip_locked_until' => now()->addMinutes(3)]);
    $oldHash = $employee->nip_hash;

    $response = $this->post(route('admin.employees.nip.reset', $employee));
    $nip = session('nip_once');
    $employee->refresh();

    expect($nip)->toMatch('/^\d{6}$/')
        ->and(Hash::check($nip, $employee->nip_hash))->toBeTrue()
        ->and($employee->nip_hash)->not->toBe($oldHash)
        ->and($employee->nip_must_change)->toBeTrue()
        ->and($employee->failed_nip_attempts)->toBe(0)
        ->and($employee->nip_locked_until)->toBeNull();

    $this->followRedirects($response)->assertSee($nip);
    $this->get(route('admin.employees.show', $employee))->assertDontSee($nip);
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain($nip);
    expect(AuditLog::where('action', 'employee.nip_reset')->exists())->toBeTrue();
});

it('RN-NIP-05 el administrador puede desbloquear el NIP', function () {
    signIn(User::factory()->admin()->create());
    $employee = Employee::factory()->create(['failed_nip_attempts' => 5, 'nip_locked_until' => now()->addMinutes(5)]);

    $this->post(route('admin.employees.nip.unlock', $employee))->assertRedirect();

    expect($employee->fresh())->failed_nip_attempts->toBe(0)->nip_locked_until->toBeNull();
});

it('el hash del NIP nunca se serializa', function () {
    expect(Employee::factory()->create()->toArray())->not->toHaveKey('nip_hash');
});
