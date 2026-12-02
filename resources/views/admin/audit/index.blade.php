@extends('layouts.app')
@section('title', 'Auditoría')
@section('heading', 'Auditoría')
@section('content')
    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-3"><input name="action" value="{{ $filters['action'] ?? '' }}" class="form-control" placeholder="Acción (ej. user.)"></div>
        <div class="col-sm-3"><input name="entity_type" value="{{ $filters['entity_type'] ?? '' }}" class="form-control" placeholder="Entidad (ej. User)"></div>
        <div class="col-sm-2"><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="Desde"></div>
        <div class="col-sm-2"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="Hasta"></div>
        <div class="col-sm-2"><button class="btn btn-primary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td>{{ \App\Support\CompanyTime::format($log->created_at) }}</td>
                    <td>{{ $log->user?->name ?? '—' }}</td>
                    <td>{{ $log->action }}</td>
                    <td>{{ $log->entity_type }} {{ $log->entity_id }}</td>
                    <td>{{ $log->ip_address }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Sin registros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links('pagination::bootstrap-5') }}
@endsection
