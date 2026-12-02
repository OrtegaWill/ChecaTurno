@extends('layouts.app')
@section('title', 'Empleados')
@section('heading', 'Empleados')
@section('content')
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><input name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Número o nombre" aria-label="Buscar"></div>
        <div class="col-md-2">
            <select name="status" class="form-select" aria-label="Estado">
                <option value="">Todos los estados</option>
                @foreach (\App\Enums\EmployeeStatus::cases() as $s)
                    <option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select name="department_id" class="form-select" aria-label="Departamento">
                <option value="">Todos los departamentos</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(($filters['department_id'] ?? '') == $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="supervisor_id" class="form-select" aria-label="Supervisor">
                <option value="">Todos los supervisores</option>
                @foreach ($supervisors as $s)<option value="{{ $s->id }}" @selected(($filters['supervisor_id'] ?? '') == $s->id)>{{ $s->fullName() }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-outline-primary">Filtrar</button><a class="btn btn-primary" href="{{ route('admin.employees.create') }}">Nuevo</a></div>
    </form>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead><tr><th>No.</th><th>Nombre</th><th>Departamento</th><th>Puesto</th><th>Supervisor</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($employees as $e)
                <tr>
                    <td>{{ $e->employee_code }}</td>
                    <td>{{ $e->fullName() }}</td>
                    <td>{{ $e->department?->name }}</td>
                    <td>{{ $e->position?->name }}</td>
                    <td>{{ $e->supervisor?->fullName() }}</td>
                    <td><span class="badge text-bg-{{ $e->status->badge() }}">{{ $e->status->label() }}</span></td>
                    <td><a href="{{ route('admin.employees.show', $e) }}">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted">Sin empleados con esos criterios.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links('pagination::bootstrap-5') }}
@endsection
