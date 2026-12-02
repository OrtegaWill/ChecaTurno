@extends('layouts.app')
@section('title', 'Computadoras autorizadas')
@section('heading', 'Computadoras autorizadas')
@section('content')
    @if (session('activation'))
        @php($a = session('activation'))
        <div class="alert alert-warning" role="alert">
            <div class="fw-semibold">Código de activación para «{{ $a['name'] }}»</div>
            <div class="display-6 font-monospace my-2" id="activation-code">{{ $a['code'] }}</div>
            <div><span data-countdown="{{ $a['expires_at'] }}">Caduca a las {{ $a['expires_local'] }}</span></div>
            <div class="small mt-2">Escríbelo en la computadora destino, en <strong>{{ route('clock.activate') }}</strong>. Se muestra una sola vez: si lo pierdes, genera otro.</div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.devices.store') }}" class="row g-2 mb-4">@csrf
        <div class="col-md-5"><input name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" placeholder="Alias del equipo, por ejemplo Recepción" aria-label="Alias" maxlength="100" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-3"><button class="btn btn-primary w-100">Agregar equipo y generar código</button></div>
    </form>
    @error('device')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('reason')<div class="alert alert-danger">{{ $message }}</div>@enderror

    @if (\App\Actions\Devices\ReviewDevices::isDue())
        <form method="POST" action="{{ route('admin.devices.review') }}" class="alert alert-warning d-flex justify-content-between align-items-center">@csrf
            <span>Toca la revisión mensual de equipos activos: confirma que cada uno sigue en uso y en su lugar.</span>
            <button class="btn btn-sm btn-warning">Marcar revisión realizada</button>
        </form>
    @endif

    <div class="mb-3 d-flex gap-2 flex-wrap">
        <a class="btn btn-sm {{ $status ? 'btn-outline-secondary' : 'btn-secondary' }}" href="{{ route('admin.devices.index') }}">Todos</a>
        @foreach ($statuses as $s)
            <a class="btn btn-sm {{ $status === $s ? 'btn-secondary' : 'btn-outline-secondary' }}" href="{{ route('admin.devices.index', ['status' => $s->value]) }}">{{ $s->label() }}</a>
        @endforeach
    </div>

    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Equipo</th><th>Estado</th><th>Activado</th><th>Último uso</th><th>Última IP</th><th>Navegador</th><th>Creado por</th><th></th></tr></thead>
        <tbody>
        @forelse ($devices as $d)
            <tr>
                <td><a href="{{ route('admin.devices.show', $d) }}">{{ $d->name }}</a></td>
                <td><span class="badge text-bg-{{ $d->status->badge() }}">{{ $d->status->label() }}</span>@if ($d->ip_anomaly_at) <span class="badge text-bg-warning" title="Usado desde una red distinta a la habitual">Cambio de IP</span>@endif</td>
                <td>{{ $d->activated_at ? \App\Support\CompanyTime::format($d->activated_at) : '—' }}</td>
                <td>{{ $d->last_used_at ? \App\Support\CompanyTime::format($d->last_used_at) : '—' }}</td>
                <td>{{ $d->last_ip ?? '—' }}</td>
                <td>{{ $d->user_agent_summary ?? '—' }}</td>
                <td>{{ $d->createdBy?->name ?? '—' }}</td>
                <td class="text-nowrap">
                    @if ($d->status === \App\Enums\DeviceStatus::Pending)
                        <form method="POST" action="{{ route('admin.devices.code', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Generar otro código</button></form>
                    @elseif ($d->status === \App\Enums\DeviceStatus::Active)
                        <form method="POST" action="{{ route('admin.devices.disable', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-warning">Desactivar</button></form>
                    @elseif ($d->status === \App\Enums\DeviceStatus::Disabled)
                        <form method="POST" action="{{ route('admin.devices.enable', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success">Reactivar</button></form>
                    @elseif ($d->status === \App\Enums\DeviceStatus::Revoked)
                        <form method="POST" action="{{ route('admin.devices.code', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Reautorizar</button></form>
                    @endif
                    @if ($d->status !== \App\Enums\DeviceStatus::Revoked)
                        <a class="btn btn-sm btn-outline-danger" href="{{ route('admin.devices.show', $d) }}#revocar">Revocar</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted">Sin equipos{{ $status ? ' en este estado' : '' }}.</td></tr>
        @endforelse
        </tbody></table></div>
    <p class="text-muted small">Recomendación: equipo dedicado, navegador en modo quiosco, cuenta del sistema sin permisos de administrador, perfil del navegador sin sincronizar y sin guardar contraseñas.</p>
@endsection
