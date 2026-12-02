@extends('layouts.app')
@section('title', 'Eventos de seguridad')
@section('heading', 'Eventos de seguridad')
@section('content')
    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-4"><input name="event_type" value="{{ $filters['event_type'] ?? '' }}" class="form-control" placeholder="Tipo (ej. ACCESS_DENIED)"></div>
        <div class="col-sm-3"><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="Desde"></div>
        <div class="col-sm-3"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="Hasta"></div>
        <div class="col-sm-2"><button class="btn btn-primary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Usuario</th><th>IP</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse ($events as $event)
                <tr>
                    <td>{{ \App\Support\CompanyTime::format($event->created_at) }}</td>
                    <td>{{ $event->event_type }}</td>
                    <td>{{ $event->user?->name ?? '—' }}</td>
                    <td>{{ $event->ip_address }}</td>
                    <td>{{ $event->details }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Sin eventos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $events->links('pagination::bootstrap-5') }}
@endsection
