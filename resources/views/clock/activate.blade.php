@extends('layouts.guest')
@section('title', 'Activar equipo · ChecaTurno')
@section('content')
    <h2 class="h5">Activar esta computadora</h2>
    <p class="text-muted">Escribe el código de 8 caracteres que te dio el administrador. Vence a los pocos minutos y solo sirve una vez.</p>
    <form method="POST" action="{{ route('clock.activate.store') }}" autocomplete="off" novalidate>@csrf
        <div class="mb-3">
            <label class="form-label" for="code">Código de activación</label>
            <input id="code" name="code" class="form-control form-control-lg text-uppercase @error('code') is-invalid @enderror" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary w-100">Activar equipo</button>
    </form>
@endsection
