@extends('layouts.app')
@section('title', 'Mis permisos')
@section('heading', 'Mis permisos')
@section('content')
    <div class="card mb-4"><div class="card-header">Solicitar un permiso</div><div class="card-body">
        <form method="POST" action="{{ route('me.permissions.store') }}" class="row g-2">@csrf
            <div class="col-md-3"><label class="form-label" for="permission_type">Tipo</label>
                <select id="permission_type" name="permission_type" class="form-select">@foreach ($types as $t)<option value="{{ $t->value }}" @selected(old('permission_type') === $t->value)>{{ $t->label() }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="start_at">Inicio</label><input id="start_at" type="datetime-local" name="start_at" value="{{ old('start_at') }}" class="form-control @error('start_at') is-invalid @enderror" required>@error('start_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-3"><label class="form-label" for="end_at">Fin</label><input id="end_at" type="datetime-local" name="end_at" value="{{ old('end_at') }}" class="form-control @error('end_at') is-invalid @enderror" required>@error('end_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label" for="reason">Motivo (obligatorio)</label><input id="reason" name="reason" maxlength="500" value="{{ old('reason') }}" class="form-control @error('reason') is-invalid @enderror" required>@error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><button class="btn btn-primary">Enviar solicitud</button> <span class="small text-muted">Un permiso aprobado no se descuenta de tus vacaciones y justifica retardos, salidas anticipadas y faltas dentro de su rango.</span></div>
        </form>
    </div></div>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Tipo</th><th>Rango</th><th>Motivo</th><th>Estado</th><th>Comentario del revisor</th><th></th></tr></thead>
        <tbody>
        @forelse ($requests as $r)
            <tr><td>{{ $r->permission_type->label() }}</td><td>{{ \App\Support\CompanyTime::format($r->start_at) }} – {{ \App\Support\CompanyTime::format($r->end_at) }}</td><td>{{ $r->reason }}</td>
                <td><span class="badge text-bg-{{ $r->status->badge() }}">{{ $r->status->label() }}</span></td><td>{{ $r->review_comment }}</td>
                <td>@if ($r->status === \App\Enums\RequestStatus::Pending)<form method="POST" action="{{ route('me.permissions.cancel', $r) }}">@csrf<button class="btn btn-sm btn-outline-danger">Cancelar</button></form>@endif</td></tr>
        @empty <tr><td colspan="6" class="text-muted">Aún no has solicitado permisos.</td></tr>
        @endforelse
        </tbody></table></div>
@endsection
