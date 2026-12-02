@extends('layouts.app')
@section('title', 'Mi asistencia')
@section('heading', 'Mi asistencia')
@section('content')
    @if ($employee === null)
        <div class="card"><div class="card-body text-muted">Tu usuario no está ligado a una ficha de empleado, así que no hay asistencia que mostrar.</div></div>
    @else
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="card h-100"><div class="card-body">
                <div class="text-muted small">Saldo de vacaciones {{ $year }}</div>
                <div class="display-6">{{ $balance ? rtrim(rtrim(number_format((float) $balance->days_available, 2), '0'), '.') : '0' }} <small class="fs-6 text-muted">días</small></div>
                <a href="{{ route('me.vacations.index') }}">Ver historial y solicitar</a>
            </div></div></div>
            <div class="col-md-4"><div class="card h-100"><div class="card-body">
                <div class="text-muted small">Solicitudes pendientes</div>
                <div class="display-6">{{ $pendingVacations + $pendingPermissions }}</div>
                <a href="{{ route('me.vacations.index') }}">Vacaciones</a> · <a href="{{ route('me.permissions.index') }}">Permisos</a>
            </div></div></div>
            <div class="col-md-4"><div class="card h-100"><div class="card-body">
                <div class="text-muted small">Incidencias por atender</div>
                <div class="display-6">{{ $incidents->count() }}</div>
                <a href="{{ route('incidents.index', ['estado' => 'ALL']) }}">Ver todas mis incidencias</a>
            </div></div></div>
        </div>
        <h2 class="h5">Incidencias abiertas o rechazadas</h2>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($incidents as $i)
                <tr><td>{{ $i->incident_date->format('d/m/Y') }}</td><td>{{ $i->type->name }}</td><td><span class="badge text-bg-{{ $i->status->badge() }}">{{ $i->status->label() }}</span></td><td><a href="{{ route('incidents.show', $i) }}">Ver</a></td></tr>
            @empty <tr><td colspan="4" class="text-muted">No tienes incidencias por atender.</td></tr>
            @endforelse
            </tbody></table></div>
    @endif
@endsection
