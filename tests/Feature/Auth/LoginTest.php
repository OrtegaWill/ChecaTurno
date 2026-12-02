<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

const PASSWORD = 'password-de-prueba';

it('RF-AUT-01 inicia sesión y regenera la sesión', function () {
    $user = User::factory()->supervisor()->create(['email' => 'sup@example.com']);

    $this->get(route('login'))->assertOk();
    $old = session()->getId();

    $this->post(route('login'), ['email' => 'sup@example.com', 'password' => PASSWORD])
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($old)
        ->and($user->fresh()->last_login_at)->not->toBeNull();
    expect(AuditLog::where('action', 'auth.login')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('RF-AUT-01 cierra sesión por POST', function () {
    $user = User::factory()->admin()->create();

    $this->actingAs($user)->withSession(['auth_role_id' => $user->role_id])
        ->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
    $this->get('/salir')->assertStatus(405);
});

it('CA-AUT-01 el sexto intento fallido en un minuto es limitado y nunca revela si el correo existe', function () {
    RateLimiter::clear('x');
    User::factory()->create(['email' => 'real@example.com']);

    for ($i = 1; $i <= 5; $i++) {
        $this->post(route('login'), ['email' => 'real@example.com', 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['email' => 'Credenciales incorrectas.']);
    }

    $response = $this->post(route('login'), ['email' => 'real@example.com', 'password' => PASSWORD]);
    $sixth = data_get(session('errors'), 'default.messages.email.0', '');

    $this->assertGuest();
    expect($sixth)->toContain('Demasiados intentos');

    // Mismo mensaje para un correo inexistente y uno real con contraseña mala.
    $this->post(route('login'), ['email' => 'nadie@example.com', 'password' => 'incorrecta'])
        ->assertSessionHasErrors(['email' => 'Credenciales incorrectas.']);
});

it('los intentos fallidos quedan en eventos de seguridad sin correo ni contraseña', function () {
    $this->post(route('login'), ['email' => 'secreto@example.com', 'password' => 'clave-secreta-123']);

    $event = SecurityEvent::where('event_type', 'LOGIN_FAILED')->firstOrFail();
    expect(json_encode($event->toArray()))->not->toContain('secreto@example.com')->not->toContain('clave-secreta-123');
});

it('RN-ROL-06 un usuario desactivado no puede iniciar sesión', function () {
    User::factory()->inactive()->create(['email' => 'baja@example.com']);

    $this->post(route('login'), ['email' => 'baja@example.com', 'password' => PASSWORD])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('CA-AUT-02 un usuario desactivado con sesión abierta pierde la sesión en la siguiente solicitud', function () {
    $user = User::factory()->employee()->create();
    $this->actingAs($user)->withSession(['auth_role_id' => $user->role_id])->get(route('me.home'))->assertOk();

    $user->update(['is_active' => false]);

    $this->get(route('me.home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('CA-ROL-05 cambiar el rol cierra la sesión abierta en la siguiente solicitud', function () {
    $user = User::factory()->supervisor()->create();
    $this->actingAs($user)->withSession(['auth_role_id' => $user->role_id])->get(route('team.dashboard'))->assertOk();

    $user->update(['role_id' => User::factory()->employee()->create()->role_id]);

    $this->get(route('team.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('RNF-AUT-04 caduca por inactividad: 30 min para supervisor, 60 para empleado', function () {
    $sup = User::factory()->supervisor()->create();
    $emp = User::factory()->employee()->create();

    $this->actingAs($sup)->withSession(['auth_role_id' => $sup->role_id, 'last_activity_at' => time() - 31 * 60])
        ->get(route('team.dashboard'))->assertRedirect(route('login'));

    $this->actingAs($emp)->withSession(['auth_role_id' => $emp->role_id, 'last_activity_at' => time() - 45 * 60])
        ->get(route('me.home'))->assertOk();

    $this->actingAs($emp)->withSession(['auth_role_id' => $emp->role_id, 'last_activity_at' => time() - 61 * 60])
        ->get(route('me.home'))->assertRedirect(route('login'));
});

it('RNF-AUT-05 los formularios incluyen el token CSRF', function () {
    $this->get(route('login'))->assertSee('name="_token"', false);
});
