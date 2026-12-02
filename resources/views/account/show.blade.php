@extends('layouts.app')
@section('title', 'Mi cuenta')
@section('heading', 'Mi cuenta')
@section('content')
    <div class="card" style="max-width: 520px;">
        <div class="card-body">
            <dl class="row mb-4">
                <dt class="col-sm-4">Nombre</dt><dd class="col-sm-8">{{ auth()->user()->name }}</dd>
                <dt class="col-sm-4">Correo</dt><dd class="col-sm-8">{{ auth()->user()->email }}</dd>
                <dt class="col-sm-4">Rol</dt><dd class="col-sm-8">{{ auth()->user()->roleName()->label() }}</dd>
            </dl>
            <h2 class="h5">Cambiar contraseña</h2>
            <form method="POST" action="{{ route('account.password') }}" novalidate>
                @csrf @method('PUT')
                @foreach ([['current_password', 'Contraseña actual', 'current-password'], ['password', 'Nueva contraseña (mínimo 10 caracteres)', 'new-password'], ['password_confirmation', 'Confirmar nueva contraseña', 'new-password']] as [$name, $label, $auto])
                    <div class="mb-3">
                        <label for="{{ $name }}" class="form-label">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" class="form-control @error($name) is-invalid @enderror" autocomplete="{{ $auto }}" required>
                        @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <button class="btn btn-primary" type="submit">Actualizar contraseña</button>
            </form>
        </div>
    </div>
@endsection
