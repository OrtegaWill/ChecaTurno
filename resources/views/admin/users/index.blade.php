@extends('layouts.app')
@section('title', 'Usuarios')
@section('heading', 'Usuarios')
@section('content')
    <div class="mb-3"><a class="btn btn-primary" href="{{ route('admin.users.create') }}">Nuevo usuario</a></div>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @foreach ($users as $u)
                <tr>
                    <td>{{ $u->name }}</td>
                    <td>{{ $u->email }}</td>
                    <td>{{ $u->roleName()->label() }}</td>
                    <td>{!! $u->is_active ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' !!}</td>
                    <td><a href="{{ route('admin.users.edit', $u) }}">Editar</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links('pagination::bootstrap-5') }}
@endsection
