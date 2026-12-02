@extends('layouts.app')
@section('title', 'Correcciones de checadas')
@section('heading', 'Correcciones de checadas')
@section('content')
    <p class="text-muted small">La checada original nunca se modifica ni se borra: una corrección es un movimiento nuevo con autor, motivo y fecha. El supervisor propone; el administrador aprueba.</p>
    <form method="POST" action="{{ route('corrections.search') }}" class="row g-2 mb-4 align-items-end">@csrf
        <div class="col-md-4"><label class="form-label" for="employee_id">Empleado</label>
            <select id="employee_id" name="employee_id" class="form-select" required><option value="">Elige…</option>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label" for="date">Fecha laboral</label><input id="date" type="date" name="date" max="{{ $today }}" value="{{ $today }}" class="form-control" required></div>
        <div class="col-auto"><button class="btn btn-primary">Ver checadas del día</button></div>
    </form>

    <h2 class="h5">Pendientes de aprobación</h2>
    <div class="table-responsive mb-4"><table class="table align-middle">
        <thead><tr><th>Empleado</th><th>Fecha</th><th>Tipo</th><th>Detalle</th><th>Motivo</th><th>Propuso</th>@can('corrections.approve')<th style="min-width:330px">Resolver</th>@endcan</tr></thead>
        <tbody>
        @forelse ($pending as $c)
            <tr>
                <td>{{ $c->employee->fullName() }}</td><td><a href="{{ route('corrections.day', [$c->employee_id, $c->work_date->toDateString()]) }}">{{ $c->work_date->format('d/m/Y') }}</a></td>
                <td>{{ $c->correction_type->label() }}</td>
                <td>@include('corrections._detail', ['c' => $c])</td>
                <td>{{ $c->reason }}</td><td>{{ $c->creator->name }}</td>
                @can('corrections.approve')
                    <td><form method="POST" action="{{ route('corrections.approve', $c) }}" class="d-inline">@csrf<button class="btn btn-sm btn-success">Aprobar</button></form>
                        <form method="POST" action="{{ route('corrections.reject', $c) }}" class="d-inline-flex gap-1 ms-1">@csrf<input name="comment" class="form-control form-control-sm" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo" maxlength="500" required><button class="btn btn-sm btn-outline-danger">Rechazar</button></form></td>
                @endcan
            </tr>
        @empty <tr><td colspan="7" class="text-muted">Sin correcciones pendientes.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Historial reciente</h2>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Empleado</th><th>Fecha</th><th>Tipo</th><th>Estado</th><th>Propuso</th><th>Resolvió</th><th>Motivo</th></tr></thead>
        <tbody>
        @foreach ($history as $c)
            <tr><td>{{ $c->employee->fullName() }}</td><td>{{ $c->work_date->format('d/m/Y') }}</td><td>{{ $c->correction_type->label() }}</td>
                <td><span class="badge text-bg-{{ $c->status === 'APPROVED' ? 'success' : 'danger' }}">{{ $c->status === 'APPROVED' ? 'Aprobada' : 'Rechazada' }}</span></td>
                <td>{{ $c->creator->name }}</td><td>{{ $c->approver?->name }}</td><td>{{ $c->reason }}@if ($c->review_comment) <em class="text-muted">· {{ $c->review_comment }}</em>@endif</td></tr>
        @endforeach
        </tbody></table></div>
@endsection
