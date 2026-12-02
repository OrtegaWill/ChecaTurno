@php($err = fn (string $n) => $errors->has($n) ? 'is-invalid' : '')
@if ($locked)
    <div class="alert alert-info">Este horario ya se usó: no se puede cambiar su tolerancia ni sus días. Puedes renombrarlo o desactivarlo, o duplicarlo desde la lista.</div>
@endif
@error('days')<div class="alert alert-danger">{{ $message }}</div>@enderror
<div class="row g-3 mb-3">
    <div class="col-md-5"><label for="name" class="form-label">Nombre</label>
        <input id="name" name="name" value="{{ old('name', $schedule->name) }}" class="form-control {{ $err('name') }}" required maxlength="100">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="late_tolerance_minutes" class="form-label">Tolerancia de retardo (min)</label>
        <input id="late_tolerance_minutes" name="late_tolerance_minutes" type="number" min="0" max="60" value="{{ old('late_tolerance_minutes', $schedule->late_tolerance_minutes) }}" class="form-control {{ $err('late_tolerance_minutes') }}" @readonly($locked)>@error('late_tolerance_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3 d-flex align-items-end"><div class="form-check"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $schedule->is_active))><label class="form-check-label" for="is_active">Activo</label></div></div>
</div>
<table class="table table-sm align-middle">
    <thead><tr><th>Día</th><th>Trabaja</th><th>Entrada</th><th>Salida</th></tr></thead>
    <tbody>
    @foreach (\App\Models\WorkScheduleDay::WEEKDAYS as $n => $label)
        @php($day = $days[$n] ?? null)
        <tr>
            <td>{{ $label }}</td>
            <td><input type="checkbox" class="form-check-input" name="days[{{ $n }}][work]" value="1" aria-label="Trabaja el {{ $label }}" @checked(old("days.$n.work", $day !== null)) @disabled($locked)></td>
            <td><input type="time" name="days[{{ $n }}][start]" value="{{ old("days.$n.start", $day?->startHm()) }}" class="form-control form-control-sm {{ $err("days.$n.start") }}" aria-label="Entrada {{ $label }}" @readonly($locked)>@error("days.$n.start")<div class="invalid-feedback">{{ $message }}</div>@enderror</td>
            <td><input type="time" name="days[{{ $n }}][end]" value="{{ old("days.$n.end", $day?->endHm()) }}" class="form-control form-control-sm {{ $err("days.$n.end") }}" aria-label="Salida {{ $label }}" @readonly($locked)>@error("days.$n.end")<div class="invalid-feedback">{{ $message }}</div>@enderror</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="text-muted small">Si la salida es menor que la entrada, la jornada termina al día siguiente. Un día sin marcar es descanso.</p>
