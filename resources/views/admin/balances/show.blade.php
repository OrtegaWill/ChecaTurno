@extends('layouts.app')
@section('title', 'Saldo de '.$employee->fullName())
@section('heading', 'Saldo '.$year.' · '.$employee->fullName())
@section('content')
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Saldo disponible</div><div class="display-6">{{ $balance ? rtrim(rtrim(number_format((float) $balance->days_available, 2), '0'), '.') : '0' }}</div></div></div></div>
        <div class="col-md-8"><div class="card"><div class="card-header">Abonar o cargar días</div><div class="card-body">
            <form method="POST" action="{{ route('admin.balances.adjust', $employee) }}" class="row g-2">@csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <div class="col-md-3"><label class="form-label" for="kind">Movimiento</label><select id="kind" name="kind" class="form-select"><option value="credit">Abono (suma)</option><option value="debit">Cargo (resta)</option></select></div>
                <div class="col-md-3"><label class="form-label" for="days">Días</label><input id="days" type="number" step="0.5" min="0.5" name="days" value="{{ old('days') }}" class="form-control @error('days') is-invalid @enderror" required>@error('days')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="description">Descripción (obligatoria)</label><input id="description" name="description" maxlength="500" value="{{ old('description') }}" class="form-control @error('description') is-invalid @enderror" required>@error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><button class="btn btn-primary">Registrar movimiento</button></div>
            </form>
        </div></div></div>
    </div>
    <h2 class="h5">Movimientos</h2>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Fecha</th><th>Movimiento</th><th>Días</th><th>Descripción</th><th>Capturó</th></tr></thead>
        <tbody>
        @forelse ($movements as $m)
            <tr><td>{{ \App\Support\CompanyTime::format($m->created_at) }}</td><td>{{ $m->label() }}</td><td>{{ (float) $m->days_delta > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format((float) $m->days_delta, 2), '0'), '.') }}</td><td>{{ $m->description }}</td><td>{{ $m->creator?->name }}</td></tr>
        @empty <tr><td colspan="5" class="text-muted">Sin movimientos.</td></tr>
        @endforelse
        </tbody></table></div>
    <a href="{{ route('admin.balances.index', ['anio' => $year]) }}">Volver</a>
@endsection
