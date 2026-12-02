@extends('layouts.app')
@section('title', $device->name)
@section('heading', $device->name)
@section('content')
    @error('device')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="mb-3"><a href="{{ route('admin.devices.index') }}">&larr; Computadoras</a></div>
    <dl class="row">
        <dt class="col-sm-3">Estado</dt><dd class="col-sm-9"><span class="badge text-bg-{{ $device->status->badge() }}">{{ $device->status->label() }}</span></dd>
        <dt class="col-sm-3">Activado</dt><dd class="col-sm-9">{{ $device->activated_at ? \App\Support\CompanyTime::format($device->activated_at) : '—' }}</dd>
        <dt class="col-sm-3">Último uso</dt><dd class="col-sm-9">{{ $device->last_used_at ? \App\Support\CompanyTime::format($device->last_used_at) : '—' }}</dd>
        <dt class="col-sm-3">Última IP</dt><dd class="col-sm-9">{{ $device->last_ip ?? '—' }}</dd>
        <dt class="col-sm-3">Checadas registradas</dt><dd class="col-sm-9">{{ $punchCount }}</dd>
        @if ($device->ip_anomaly_at)
            <dt class="col-sm-3">Advertencia</dt><dd class="col-sm-9"><span class="badge text-bg-warning">Cambio de IP</span> El {{ \App\Support\CompanyTime::format($device->ip_anomaly_at) }} se usó desde otra red ({{ $device->ip_anomaly_ip }}); la habitual es {{ $device->usual_network }}.
                <form method="POST" action="{{ route('admin.devices.network', $device) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary ms-2">Es normal, confirmar red nueva</button></form></dd>
        @endif
        <dt class="col-sm-3">Navegador y sistema</dt><dd class="col-sm-9">{{ $device->user_agent_summary ?? '—' }}</dd>
        <dt class="col-sm-3">Creado por</dt><dd class="col-sm-9">{{ $device->createdBy?->name ?? '—' }}</dd>
        @if ($device->revoked_at)
            <dt class="col-sm-3">Revocado</dt><dd class="col-sm-9">{{ \App\Support\CompanyTime::format($device->revoked_at) }} · {{ $device->revocation_reason }}</dd>
        @endif
    </dl>

    @if ($device->status !== \App\Enums\DeviceStatus::Revoked)
        <form method="POST" action="{{ route('admin.devices.revoke', $device) }}" class="row g-2 mb-4" id="revocar">@csrf
            <div class="col-md-6"><input name="reason" value="{{ old('reason') }}" class="form-control @error('reason') is-invalid @enderror" placeholder="Motivo de la revocación" aria-label="Motivo" maxlength="255" required>@error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-3"><button class="btn btn-danger">Revocar equipo</button></div>
        </form>
    @endif

    <h2 class="h5">Historial</h2>
    <ul class="list-group mb-4">
        @forelse ($audit as $row)
            <li class="list-group-item">{{ \App\Support\CompanyTime::format($row->created_at) }} · {{ $row->action }} · {{ $row->user?->name ?? 'El propio equipo' }}@if($row->description) · {{ $row->description }}@endif</li>
        @empty
            <li class="list-group-item text-muted">Sin movimientos.</li>
        @endforelse
    </ul>

    <h2 class="h5">Intentos rechazados recientes</h2>
    <ul class="list-group">
        @forelse ($rejected as $event)
            <li class="list-group-item">{{ \App\Support\CompanyTime::format($event->created_at) }} · {{ $event->event_type }} · {{ $event->ip_address }}@if($event->details) · {{ $event->details }}@endif</li>
        @empty
            <li class="list-group-item text-muted">Sin intentos rechazados.</li>
        @endforelse
    </ul>
@endsection
