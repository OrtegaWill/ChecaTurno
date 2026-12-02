@extends('layouts.guest')
@section('title', 'Recuperar contraseña · ChecaTurno')
@section('content')
    <p class="text-muted">Escribe tu correo y te enviaremos un enlace (válido por 60 minutos). Si no recibes correo, pide a un administrador que restablezca tu contraseña.</p>
    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">Correo electrónico</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary w-100" type="submit">Enviar enlace</button>
        <div class="text-center mt-3"><a href="{{ route('login') }}">Volver a iniciar sesión</a></div>
    </form>
@endsection
