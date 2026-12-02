@extends('layouts.app')
@section('title', 'Nuevo usuario')
@section('heading', 'Nuevo usuario')
@section('content')
    <form method="POST" action="{{ route('admin.users.store') }}" class="card card-body" style="max-width: 520px;" novalidate>
        @csrf
        @include('admin.users._fields', ['user' => null])
        <div class="mb-3">
            <label for="password" class="form-label">Contraseña (mínimo 10 caracteres)</label>
            <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password">
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Confirmar contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" required autocomplete="new-password">
        </div>
        <div><button class="btn btn-primary" type="submit">Crear usuario</button> <a class="btn btn-link" href="{{ route('admin.users.index') }}">Cancelar</a></div>
    </form>
@endsection
