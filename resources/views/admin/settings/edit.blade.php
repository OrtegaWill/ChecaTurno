@extends('layouts.app')
@section('title', 'Configuración')
@section('heading', 'Configuración')
@section('content')
@php($err = fn (string $n) => $errors->has($n) ? 'is-invalid' : '')
@php($num = fn (string $k, string $label, int $min, int $max, string $hint = '') => compact('k', 'label', 'min', 'max', 'hint'))
<form method="POST" action="{{ route('admin.settings.update') }}" novalidate>@csrf @method('PUT')
    <div class="card mb-3"><div class="card-header">Empresa</div><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="company_name">Nombre de la empresa</label>
            <input id="company_name" name="company_name" value="{{ old('company_name', $values['company_name']) }}" class="form-control {{ $err('company_name') }}" required maxlength="80">
            <div class="form-text">Se muestra en el reloj checador.</div>@error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="company_location">Ubicación</label>
            <input id="company_location" name="company_location" value="{{ old('company_location', $values['company_location']) }}" class="form-control {{ $err('company_location') }}" required maxlength="80">
            <div class="form-text">Se muestra en el reloj checador.</div>@error('company_location')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="timezone">Zona horaria</label>
            <select id="timezone" name="timezone" class="form-select {{ $err('timezone') }}">@foreach ($timezones as $zone => $label)<option value="{{ $zone }}" @selected(old('timezone', $values['timezone']) === $zone)>{{ $label }}</option>@endforeach</select>
            <div class="form-text">Aplica hacia adelante a la fecha laboral.</div>@error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12 text-muted small">El nombre del sistema, ChecaTurno, es fijo. <a href="{{ route('clock.show') }}" target="_blank" rel="noopener">Ver reloj checador</a></div>
    </div></div>

    <div class="card mb-3"><div class="card-header">Asistencia</div><div class="card-body row g-3">
        <div class="col-12">
            <label class="form-label" for="meal_break_enabled">Registro de comida</label>
            <select id="meal_break_enabled" name="meal_break_enabled" class="form-select w-auto {{ $err('meal_break_enabled') }}">
                <option value="0" @selected(! old('meal_break_enabled', $mealBreak))>No (solo entrada y salida)</option>
                <option value="1" @selected((bool) old('meal_break_enabled', $mealBreak))>Sí (entrada, comida y salida)</option>
            </select>
            @error('meal_break_enabled')<div class="text-danger small">{{ $message }}</div>@enderror
            @if ($mealBreakPending)<div class="alert alert-info mt-2 py-2">Cambio programado: {{ $mealBreakPending['value'] ? 'activar' : 'desactivar' }} desde el {{ $mealBreakPending['from'] }} a las 00:00.</div>@endif
            <div class="form-text">Cambiarlo requiere confirmación y motivo, no debe haber jornadas abiertas y aplica desde las 00:00 del día siguiente.</div>
            <div class="row g-2 mt-1"><div class="col-md-6"><input name="meal_break_reason" value="{{ old('meal_break_reason') }}" class="form-control" placeholder="Motivo del cambio (si lo cambias)" aria-label="Motivo" maxlength="200"></div>
                <div class="col-md-6 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" id="meal_break_confirm" name="meal_break_confirm" value="1"><label class="form-check-label" for="meal_break_confirm">Confirmo el cambio del registro de comida</label></div></div></div>
        </div>
        @foreach ([
            ['late_tolerance_default_minutes', 'Tolerancia por defecto (min)', 0, 60],
            ['min_minutes_between_punches', 'Intervalo mínimo entre checadas (min)', 1, 30],
            ['max_open_shift_hours', 'Máximo de jornada abierta (h)', 8, 24],
        ] as [$k, $label, $min, $max])
            <div class="col-md-4"><label class="form-label" for="{{ $k }}">{{ $label }}</label>
                <input id="{{ $k }}" name="{{ $k }}" type="number" min="{{ $min }}" max="{{ $max }}" value="{{ old($k, $values[$k]) }}" class="form-control {{ $err($k) }}">@error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endforeach
    </div></div>

    <div class="card mb-3"><div class="card-header">Seguridad del NIP</div><div class="card-body row g-3">
        @foreach ([
            ['nip_length', 'Longitud (4 a 8 dígitos)', 4, 8],
            ['nip_max_failed_attempts', 'Intentos fallidos antes de bloquear', 3, 10],
            ['nip_lock_minutes', 'Minutos de bloqueo', 1, 60],
        ] as [$k, $label, $min, $max])
            <div class="col-md-4"><label class="form-label" for="{{ $k }}">{{ $label }}</label>
                <input id="{{ $k }}" name="{{ $k }}" type="number" min="{{ $min }}" max="{{ $max }}" value="{{ old($k, $values[$k]) }}" class="form-control {{ $err($k) }}">@error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endforeach
        <div class="col-12 text-muted small">La nueva longitud aplica a los NIP que se generen de ahora en adelante.</div>
    </div></div>
    <div class="card mb-3"><div class="card-header">Computadoras autorizadas</div><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="activation_code_minutes">Vigencia del código de activación (min)</label>
            <input id="activation_code_minutes" name="activation_code_minutes" type="number" min="5" max="60" value="{{ old('activation_code_minutes', $values['activation_code_minutes']) }}" class="form-control {{ $err('activation_code_minutes') }}">@error('activation_code_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="device_ip_restriction_enabled">Restringir el checador por IP</label>
            <select id="device_ip_restriction_enabled" name="device_ip_restriction_enabled" class="form-select {{ $err('device_ip_restriction_enabled') }}">
                <option value="0" @selected(! old('device_ip_restriction_enabled', $values['device_ip_restriction_enabled']))>No</option>
                <option value="1" @selected((bool) old('device_ip_restriction_enabled', $values['device_ip_restriction_enabled']))>Sí, solo desde las IP permitidas</option>
            </select>@error('device_ip_restriction_enabled')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="device_allowed_ips">IP o rangos permitidos</label>
            <textarea id="device_allowed_ips" name="device_allowed_ips" rows="2" class="form-control {{ $err('device_allowed_ips') }}" placeholder="200.10.5.4, 200.10.5.0/24">{{ old('device_allowed_ips', implode(', ', (array) $values['device_allowed_ips'])) }}</textarea>
            @error('device_allowed_ips')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">Separadas por coma o espacio. Aplica al checador, no a los paneles.</div></div>
    </div></div>
    <button class="btn btn-primary">Guardar configuración</button>
</form>
@endsection
