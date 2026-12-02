@extends('layouts.app')
@section('title', 'Editar usuario')
@section('heading', 'Editar usuario')
@section('content')
    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card card-body" style="max-width: 520px;" novalidate>
        @csrf @method('PUT')
        @include('admin.users._fields', ['user' => $user])
        <div class="form-check mb-3">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $user->is_active))>
            <label class="form-check-label" for="is_active">Cuenta activa</label>
            @error('is_active')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div><button class="btn btn-primary" type="submit">Guardar</button> <a class="btn btn-link" href="{{ route('admin.users.index') }}">Cancelar</a></div>
    </form>
@endsection
