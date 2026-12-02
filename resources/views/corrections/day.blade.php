@extends('layouts.app')
@section('title', 'Checadas del día')
@section('heading', $employee->fullName().' · '.\Carbon\CarbonImmutable::parse($date)->format('d/m/Y'))
@section('content')
    @if ($exportNotice)<div class="alert alert-warning" role="alert">{{ $exportNotice }}</div>@endif
    <div class="alert alert-info small mb-3">Las checadas tachadas fueron anuladas o sustituidas por una corrección aprobada; siguen visibles y en auditoría. Las correcciones pendientes no cambian los reportes.</div>

    <h2 class="h5">Checadas</h2>
    <div class="table-responsive mb-4"><table class="table table-sm align-middle">
        <thead><tr><th>#</th><th>Evento</th><th>Hora local</th><th>Origen</th><th>Vigente</th></tr></thead>
        <tbody>
        @forelse ($records as $r)
            @php($effective = in_array($r->id, $effectiveIds, true))
            <tr class="{{ $effective ? '' : 'text-decoration-line-through text-muted' }}">
                <td>{{ $r->id }}</td><td>{{ $r->event_type->label() }}</td><td>{{ \App\Support\CompanyTime::toLocal($r->recorded_at)->format('d/m/Y H:i:s') }}</td>
                <td>{{ $r->source === 'ADMIN_CORRECTION' ? 'Corrección' : 'Reloj' }}</td><td>{{ $effective ? 'Sí' : 'No (anulada)' }}</td>
            </tr>
        @empty <tr><td colspan="5" class="text-muted">Sin checadas en esta fecha laboral.</td></tr>
        @endforelse
        </tbody></table></div>

    <h2 class="h5">Correcciones del día</h2>
    <div class="table-responsive mb-4"><table class="table table-sm align-middle">
        <thead><tr><th>Tipo</th><th>Detalle</th><th>Motivo</th><th>Estado</th><th>Propuso</th><th>Aprobó</th></tr></thead>
        <tbody>
        @forelse ($corrections as $c)
            <tr><td>{{ $c->correction_type->label() }}</td><td>@include('corrections._detail', ['c' => $c])</td><td>{{ $c->reason }}</td>
                <td><span class="badge text-bg-{{ ['PENDING' => 'warning', 'APPROVED' => 'success', 'REJECTED' => 'danger'][$c->status] }}">{{ ['PENDING' => 'Pendiente', 'APPROVED' => 'Aprobada', 'REJECTED' => 'Rechazada'][$c->status] }}</span></td>
                <td>{{ $c->creator->name }}</td><td>{{ $c->approver?->name }}</td></tr>
        @empty <tr><td colspan="6" class="text-muted">Sin correcciones.</td></tr>
        @endforelse
        </tbody></table></div>

    <div class="card"><div class="card-header">{{ $canApprove ? 'Corregir (se aprueba en el mismo acto y queda en auditoría)' : 'Proponer una corrección' }}</div><div class="card-body">
        <form method="POST" action="{{ route('corrections.store', [$employee, $date]) }}" class="row g-2">@csrf
            <div class="col-md-3"><label class="form-label" for="correction_type">Tipo</label>
                <select id="correction_type" name="correction_type" class="form-select">@foreach ($types as $t)<option value="{{ $t->value }}" @selected(old('correction_type') === $t->value)>{{ $t->label() }}</option>@endforeach</select>
                <div class="form-text">Anulación: checada hecha por error. Sustitución: hora o tipo erróneo. Checada manual: omitida. Anotación: aclarar sin cambiar el cálculo.</div></div>
            <div class="col-md-3"><label class="form-label" for="attendance_record_id">Checada original</label>
                <select id="attendance_record_id" name="attendance_record_id" class="form-select"><option value="">(ninguna: checada manual)</option>
                    @foreach ($records as $r)@if (in_array($r->id, $effectiveIds, true))<option value="{{ $r->id }}" @selected(old('attendance_record_id') == $r->id)>#{{ $r->id }} · {{ $r->event_type->label() }} · {{ \App\Support\CompanyTime::toLocal($r->recorded_at)->format('H:i') }}</option>@endif @endforeach
                </select></div>
            <div class="col-md-2"><label class="form-label" for="event_type">Evento nuevo</label>
                <select id="event_type" name="event_type" class="form-select"><option value="">—</option>@foreach ($events as $e)<option value="{{ $e->value }}" @selected(old('event_type') === $e->value)>{{ $e->label() }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="recorded_at">Hora local nueva</label><input id="recorded_at" type="datetime-local" name="recorded_at" value="{{ old('recorded_at', $date.'T09:00') }}" class="form-control"></div>
            <div class="col-12"><label class="form-label" for="reason">Motivo (mínimo 10 caracteres)</label><input id="reason" name="reason" minlength="10" maxlength="500" value="{{ old('reason') }}" class="form-control @error('reason') is-invalid @enderror" required>@error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><button class="btn btn-primary">{{ $canApprove ? 'Aplicar corrección' : 'Proponer corrección' }}</button> <a class="btn btn-link" href="{{ route('corrections.index') }}">Volver</a></div>
        </form>
    </div></div>
@endsection
