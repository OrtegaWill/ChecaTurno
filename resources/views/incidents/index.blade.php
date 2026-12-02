@extends('layouts.app')
@section('title', 'Incidencias')
@section('heading', 'Incidencias')
@section('content')
    <form method="GET" class="row g-2 mb-3 align-items-end">
        <div class="col-md-2"><label class="form-label" for="estado">Estado</label>
            <select id="estado" name="estado" class="form-select">
                <option value="ALL" @selected($status === 'ALL')>Todos</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endforeach
            </select></div>
        @if ($employees->isNotEmpty())
            <div class="col-md-3"><label class="form-label" for="empleado">Empleado</label>
                <select id="empleado" name="empleado" class="form-select"><option value="">Todos</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(($filters['empleado'] ?? '') == $e->id)>{{ $e->fullName() }}</option>@endforeach
                </select></div>
        @endif
        <div class="col-md-2"><label class="form-label" for="tipo">Tipo</label>
            <select id="tipo" name="tipo" class="form-select"><option value="">Todos</option>
                @foreach ($types as $t)<option value="{{ $t->id }}" @selected(($filters['tipo'] ?? '') == $t->id)>{{ $t->name }}</option>@endforeach
            </select></div>
        <div class="col-md-2"><label class="form-label" for="desde">Desde</label><input id="desde" type="date" name="desde" value="{{ $filters['desde'] ?? '' }}" class="form-control"></div>
        <div class="col-md-2"><label class="form-label" for="hasta">Hasta</label><input id="hasta" type="date" name="hasta" value="{{ $filters['hasta'] ?? '' }}" class="form-control"></div>
        <div class="col-auto"><button class="btn btn-outline-primary">Filtrar</button></div>
        @can('incidents.create')<div class="col-auto ms-auto"><a class="btn btn-primary" href="{{ route('incidents.create') }}">Nueva incidencia manual</a></div>@endcan
    </form>
    <div class="table-responsive"><table class="table table-striped align-middle">
        <thead><tr><th>Fecha</th><th>Empleado</th><th>Tipo</th><th>Origen</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($incidents as $i)
            <tr>
                <td>{{ $i->incident_date->format('d/m/Y') }}</td>
                <td>{{ $i->employee->fullName() }}</td>
                <td>{{ $i->type->name }}</td>
                <td>{{ $i->source === 'MANUAL' ? 'Manual' : 'Sistema' }}</td>
                <td><span class="badge text-bg-{{ $i->status->badge() }}">{{ $i->status->label() }}</span></td>
                <td><a href="{{ route('incidents.show', $i) }}">Revisar</a></td>
            </tr>
        @empty <tr><td colspan="6" class="text-muted">No hay incidencias con esos filtros.</td></tr>
        @endforelse
        </tbody></table></div>
    {{ $incidents->links('pagination::bootstrap-5') }}
@endsection
