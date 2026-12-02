@extends('layouts.app')
@section('title', 'Mi equipo')
@section('heading', 'Mi equipo')
@section('content')
    <form method="GET" class="row g-2 mb-3"><div class="col-md-4"><input name="q" value="{{ $q }}" class="form-control" placeholder="Número o nombre" aria-label="Buscar"></div><div class="col-auto"><button class="btn btn-outline-primary">Buscar</button></div></form>
    <div class="table-responsive"><table class="table table-striped align-middle">
        <thead><tr><th>No.</th><th>Nombre</th><th>Departamento</th><th>Puesto</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($employees as $e)
            <tr><td>{{ $e->employee_code }}</td><td>{{ $e->fullName() }}</td><td>{{ $e->department?->name }}</td><td>{{ $e->position?->name }}</td>
                <td><span class="badge text-bg-{{ $e->status->badge() }}">{{ $e->status->label() }}</span></td>
                <td><a href="{{ route('team.employees.show', $e->id) }}">Ver</a></td></tr>
        @empty <tr><td colspan="6" class="text-muted">No tienes empleados a cargo.</td></tr>
        @endforelse
        </tbody></table></div>
    {{ $employees->links('pagination::bootstrap-5') }}
@endsection
