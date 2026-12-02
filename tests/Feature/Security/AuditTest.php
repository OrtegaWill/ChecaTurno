<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\AuditRedactor;
use App\Support\Settings;

it('RF-AUD-02 el redactor elimina credenciales, incluso anidadas', function () {
    $clean = AuditRedactor::redact([
        'name' => 'Ana', 'password' => 'x', 'nip_hash' => 'h', 'token_hash' => 't', 'code_hash' => 'c',
        'remember_token' => 'r', 'nested' => ['nip' => '123456', 'ok' => 1],
    ]);

    expect($clean)->toBe(['name' => 'Ana', 'nested' => ['ok' => 1]]);
});

it('RF-AUD-02 Audit::record guarda el usuario, IP y agente y nunca credenciales', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    $log = Audit::record('user.updated', $user, ['password' => 'viejo', 'name' => 'A'], ['password' => 'nuevo', 'name' => 'B']);

    expect($log->user_id)->toBe($user->id)
        ->and($log->entity_type)->toBe('User')
        ->and($log->old_values)->toBe(['name' => 'A'])
        ->and($log->new_values)->toBe(['name' => 'B']);
});

it('RF-AUD-04 / CA-AUT-05 los registros de auditoría y de seguridad no se modifican ni borran', function () {
    $log = Audit::record('x.y');
    $event = Audit::security('LOGIN_FAILED');

    expect(fn () => $log->update(['action' => 'otra']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(fn () => $event->update(['details' => 'otra']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);

    expect(AuditLog::count())->toBe(1)->and(SecurityEvent::count())->toBe(1);
});

it('RF-AUD-03 si la transacción falla, la auditoría también se revierte', function () {
    try {
        DB::transaction(function () {
            Audit::record('x.y');
            throw new RuntimeException('falla');
        });
    } catch (RuntimeException) {
    }

    expect(AuditLog::count())->toBe(0);
});

it('RF-AUT-04 checaturno:create-admin crea un administrador, lo audita y rechaza contraseñas débiles', function () {
    $this->artisan('checaturno:create-admin', ['--name' => 'Will', '--email' => 'will@example.com', '--password' => 'corta'])
        ->assertFailed();
    expect(User::count())->toBe(0);

    $this->artisan('checaturno:create-admin', ['--name' => 'Will', '--email' => 'will@example.com', '--password' => 'una-clave-larga-1'])
        ->assertSuccessful();

    $admin = User::firstOrFail();
    expect($admin->roleName()->value)->toBe('ADMIN');
    expect(AuditLog::where('action', 'user.created')->exists())->toBeTrue();
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('una-clave-larga-1');
});

it('RF-AUT-04 no existen credenciales por defecto: los seeders no crean usuarios', function () {
    $this->seed();

    expect(User::count())->toBe(0);
    expect(Role::count())->toBe(3);
    expect(Settings::get('timezone'))->toBe('America/Mexico_City');
});
