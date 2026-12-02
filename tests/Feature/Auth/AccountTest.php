<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function actingWithSession(User $user): void
{
    test()->actingAs($user)->withSession(['auth_role_id' => $user->role_id]);
}

it('RF-AUT-03 cambia la contraseña pidiendo la actual y lo audita sin guardar contraseñas', function () {
    $user = User::factory()->employee()->create();
    actingWithSession($user);

    $this->put(route('account.password'), [
        'current_password' => 'incorrecta', 'password' => 'nueva-clave-segura', 'password_confirmation' => 'nueva-clave-segura',
    ])->assertSessionHasErrors('current_password');

    $this->put(route('account.password'), [
        'current_password' => 'password-de-prueba', 'password' => 'nueva-clave-segura', 'password_confirmation' => 'nueva-clave-segura',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('nueva-clave-segura', $user->fresh()->password))->toBeTrue();
    $log = AuditLog::where('action', 'auth.password_changed')->firstOrFail();
    expect(json_encode($log->toArray()))->not->toContain('nueva-clave-segura');
});

it('RNF-AUT-01 rechaza contraseñas de menos de 10 caracteres', function () {
    $user = User::factory()->employee()->create();
    actingWithSession($user);

    $this->put(route('account.password'), [
        'current_password' => 'password-de-prueba', 'password' => 'corta123', 'password_confirmation' => 'corta123',
    ])->assertSessionHasErrors('password');
});

it('RF-AUT-02 recupera la contraseña con un enlace de un solo uso', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post(route('password.email'), ['email' => 'ana@example.com'])->assertSessionHas('status');
    // Un correo inexistente recibe la misma respuesta.
    $this->post(route('password.email'), ['email' => 'nadie@example.com'])->assertSessionHas('status');

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $payload = ['token' => $token, 'email' => 'ana@example.com', 'password' => 'otra-clave-segura-1', 'password_confirmation' => 'otra-clave-segura-1'];
    $this->post(route('password.update'), $payload)->assertRedirect(route('login'));
    expect(Hash::check('otra-clave-segura-1', $user->fresh()->password))->toBeTrue();

    // El mismo enlace no sirve dos veces.
    $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
});

it('RF-AUT-02 el enlace caduca a los 60 minutos', function () {
    expect(config('auth.passwords.users.expire'))->toBe(60);
});
