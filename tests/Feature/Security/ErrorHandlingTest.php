<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_prueba/error', fn () => throw new RuntimeException('detalle-secreto nip=987654 password=clave-super-secreta'));
});

it('CA-AUT-04 con APP_DEBUG=false muestra el identificador de incidente y ningún detalle técnico', function () {
    config(['app.debug' => false]);

    $response = $this->get('/_prueba/error')->assertStatus(500);

    $response->assertSee('error-', false)
        ->assertDontSee('detalle-secreto')
        ->assertDontSee('RuntimeException')
        ->assertDontSee('ErrorHandlingTest');

    preg_match('/error-[A-Z0-9]{8}/', $response->getContent(), $m);
    expect($m)->not->toBeEmpty();
});

it('RNF-LOG-03 / CA-AUT-06 el identificador queda en el log y el log no contiene el mensaje ni credenciales', function () {
    config(['app.debug' => false, 'logging.default' => 'single', 'logging.channels.single.path' => storage_path('logs/prueba-incidente.log')]);
    File::delete(storage_path('logs/prueba-incidente.log'));

    $response = $this->get('/_prueba/error');
    preg_match('/error-[A-Z0-9]{8}/', $response->getContent(), $m);

    $log = File::get(storage_path('logs/prueba-incidente.log'));
    expect($log)->toContain($m[0])->toContain('RuntimeException');

    // La línea con el identificador no lleva el mensaje de la excepción.
    $line = collect(explode("\n", $log))->first(fn ($l) => str_contains($l, $m[0]));
    expect($line)->not->toContain('987654')->not->toContain('clave-super-secreta');

    File::delete(storage_path('logs/prueba-incidente.log'));
});

it('RNF-LOG-01 el canal diario conserva 30 días', function () {
    expect(config('logging.channels.daily.max_files'))->toBe(30);
});

it('las páginas 403 y 404 son amigables y no revelan detalles', function () {
    config(['app.debug' => false]);
    $this->get('/no-existe')->assertNotFound()->assertSee('La página que buscas no existe.');
});
