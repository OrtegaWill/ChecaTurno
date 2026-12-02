<?php

declare(strict_types=1);

it('RNF-SEG-02 envía las cabeceras de seguridad', function () {
    $response = $this->get(route('login'));

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")->toContain("frame-ancestors 'none'");
});

it('RNF-SEG-01 envía HSTS cuando la solicitud es HTTPS', function () {
    $this->get('https://localhost/entrar')->assertHeader('Strict-Transport-Security');
});

it('RNF-AUT-04 la cookie de sesión es HttpOnly y SameSite=Lax', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});
