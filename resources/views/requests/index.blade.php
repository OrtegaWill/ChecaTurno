@extends('layouts.app')
@section('title', 'Solicitudes')
@section('heading', 'Solicitudes de vacaciones y permisos')
@section('content')
    <p class="text-muted small">Las solicitudes de un supervisor las resuelve el administrador; nadie resuelve las propias, salvo el administrador.</p>

    <h2 class="h5">Vacaciones pendientes</h2>
    <div class="table-responsive mb-4"><table class="table align-middle">
        <thead><tr><th>Empleado</th><th>Fechas</th><th>Días</th><th>Comentario del empleado</th><th style="min-width:340px">Resolver</th></tr></thead>
        <tbody>
        @forelse ($pendingVacations as $v)
            <tr>
                <td>{{ $v->employee->fullName() }}</td>
                <td>{{ $v->start_date->format('d/m/Y') }} – {{ $v->end_date->format('d/m/Y') }}</td>
                <td>{{ rtrim(rtrim(number_format((float) $v->requested_days, 2), '0'), '.') }}</td>
                <td>{{ $v->reason }}</td>
                <td>@include('requests._resolve', ['approve' => route('requests.vacations.approve', $v), 'reject' => route('requests.vacations.reject', $v), 'id' => 'v'.$v->id])</td>
            </tr>
        @empty <tr><td colspan="5" class="text-muted">Sin vacaciones pendientes.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Permisos pendientes</h2>
    <div class="table-responsive mb-4"><table class="table align-middle">
        <thead><tr><th>Empleado</th><th>Tipo</th><th>Rango</th><th>Motivo</th><th style="min-width:340px">Resolver</th></tr></thead>
        <tbody>
        @forelse ($pendingPermissions as $p)
            <tr>
                <td>{{ $p->employee->fullName() }}</td>
                <td>{{ $p->permission_type->label() }}@if ($p->permission_type === \App\Enums\PermissionType::Unpaid) <span class="badge text-bg-warning">Sin goce</span>@endif</td>
                <td>{{ \App\Support\CompanyTime::format($p->start_at) }} – {{ \App\Support\CompanyTime::format($p->end_at) }}</td>
                <td>{{ $p->reason }}</td>
                <td>@include('requests._resolve', ['approve' => route('requests.permissions.approve', $p), 'reject' => route('requests.permissions.reject', $p), 'id' => 'p'.$p->id])</td>
            </tr>
        @empty <tr><td colspan="5" class="text-muted">Sin permisos pendientes.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Vacaciones aprobadas que aún no comienzan</h2>
    <div class="table-responsive mb-4"><table class="table table-sm align-middle">
        <thead><tr><th>Empleado</th><th>Fechas</th><th>Días</th><th></th></tr></thead>
        <tbody>
        @forelse ($upcomingVacations as $v)
            <tr><td>{{ $v->employee->fullName() }}</td><td>{{ $v->start_date->format('d/m/Y') }} – {{ $v->end_date->format('d/m/Y') }}</td><td>{{ rtrim(rtrim(number_format((float) $v->requested_days, 2), '0'), '.') }}</td>
                <td>@can('review', $v->employee)<form method="POST" action="{{ route('requests.vacations.cancel', $v) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-danger">Cancelar y devolver días</button></form>@endcan</td></tr>
        @empty <tr><td colspan="4" class="text-muted">Ninguna.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Resueltas recientemente</h2>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Tipo</th><th>Empleado</th><th>Detalle</th><th>Estado</th><th>Resolvió</th><th>Comentario</th></tr></thead>
        <tbody>
        @foreach ($recentVacations as $v)
            <tr><td>Vacaciones</td><td>{{ $v->employee->fullName() }}</td><td>{{ $v->start_date->format('d/m/Y') }} – {{ $v->end_date->format('d/m/Y') }}</td><td><span class="badge text-bg-{{ $v->status->badge() }}">{{ $v->status->label() }}</span></td><td>{{ $v->reviewer?->name }}</td><td>{{ $v->review_comment }}</td></tr>
        @endforeach
        @foreach ($recentPermissions as $p)
            <tr><td>Permiso</td><td>{{ $p->employee->fullName() }}</td><td>{{ \App\Support\CompanyTime::format($p->start_at) }} – {{ \App\Support\CompanyTime::format($p->end_at) }}</td><td><span class="badge text-bg-{{ $p->status->badge() }}">{{ $p->status->label() }}</span></td><td>{{ $p->reviewer?->name }}</td><td>{{ $p->review_comment }}</td></tr>
        @endforeach
        </tbody></table></div>
@endsection
