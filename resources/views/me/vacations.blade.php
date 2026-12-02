@extends('layouts.app')
@section('title', 'Mis vacaciones')
@section('heading', 'Mis vacaciones')
@section('content')
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card h-100"><div class="card-body">
            <div class="text-muted small">Saldo disponible {{ $year }}</div>
            <div class="display-6">{{ $balance ? rtrim(rtrim(number_format((float) $balance->days_available, 2), '0'), '.') : '0' }} <small class="fs-6 text-muted">días</small></div>
            <div class="small text-muted">Lo captura el administrador.</div>
        </div></div></div>
        <div class="col-md-8"><div class="card h-100"><div class="card-header">Solicitar vacaciones</div><div class="card-body">
            <form method="POST" action="{{ route('me.vacations.store') }}" class="row g-2">@csrf
                <div class="col-md-4"><label class="form-label" for="start_date">Desde</label><input id="start_date" type="date" name="start_date" min="{{ $today }}" value="{{ old('start_date') }}" class="form-control @error('start_date') is-invalid @enderror" required>@error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label" for="end_date">Hasta</label><input id="end_date" type="date" name="end_date" min="{{ $today }}" value="{{ old('end_date') }}" class="form-control @error('end_date') is-invalid @enderror" required>@error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><label class="form-label" for="reason">Comentario (opcional)</label><input id="reason" name="reason" maxlength="500" value="{{ old('reason') }}" class="form-control"></div>
                <div class="col-12"><button class="btn btn-primary">Enviar solicitud</button> <span class="small text-muted">Los días se calculan solos: días laborales de tu horario, sin festivos.</span></div>
            </form>
        </div></div></div>
    </div>

    <h2 class="h5">Mis solicitudes</h2>
    <div class="table-responsive mb-4"><table class="table table-sm align-middle">
        <thead><tr><th>Fechas</th><th>Días</th><th>Estado</th><th>Comentario del revisor</th><th></th></tr></thead>
        <tbody>
        @forelse ($requests as $r)
            <tr><td>{{ $r->start_date->format('d/m/Y') }} – {{ $r->end_date->format('d/m/Y') }}</td><td>{{ rtrim(rtrim(number_format((float) $r->requested_days, 2), '0'), '.') }}</td>
                <td><span class="badge text-bg-{{ $r->status->badge() }}">{{ $r->status->label() }}</span></td><td>{{ $r->review_comment }}</td>
                <td>@if ($r->status === \App\Enums\RequestStatus::Pending)<form method="POST" action="{{ route('me.vacations.cancel', $r) }}">@csrf<button class="btn btn-sm btn-outline-danger">Cancelar</button></form>@endif</td></tr>
        @empty <tr><td colspan="5" class="text-muted">Aún no has solicitado vacaciones.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Movimientos de mi saldo</h2>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Fecha</th><th>Movimiento</th><th>Días</th><th>Descripción</th></tr></thead>
        <tbody>
        @forelse ($movements as $m)
            <tr><td>{{ \App\Support\CompanyTime::format($m->created_at) }}</td><td>{{ $m->label() }}</td><td class="{{ (float) $m->days_delta < 0 ? 'text-danger' : 'text-success' }}">{{ (float) $m->days_delta > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format((float) $m->days_delta, 2), '0'), '.') }}</td><td>{{ $m->description }}</td></tr>
        @empty <tr><td colspan="4" class="text-muted">Sin movimientos.</td></tr>
        @endforelse
        </tbody></table></div>
@endsection
