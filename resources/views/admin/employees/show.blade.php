@extends('layouts.app')
@section('title', 'Empleado')
@section('heading', $employee->employee_code.' · '.$employee->fullName())
@section('content')
    @if (session('nip_once'))
        <div class="alert alert-warning" role="alert">
            <strong>NIP: <code class="fs-4">{{ session('nip_once') }}</code></strong><br>
            Anótalo y entrégalo al empleado ahora: no se volverá a mostrar. Deberá cambiarlo en su primer uso.
        </div>
    @endif
    @error('employee')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('effective_from')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('effective_to')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('schedule_id')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header d-flex justify-content-between">Ficha <a href="{{ route('admin.employees.edit', $employee) }}">Editar</a></div>
                <dl class="row card-body mb-0">
                    <dt class="col-sm-5">Estado</dt><dd class="col-sm-7"><span class="badge text-bg-{{ $employee->status->badge() }}">{{ $employee->status->label() }}</span></dd>
                    <dt class="col-sm-5">Ingreso</dt><dd class="col-sm-7">{{ $employee->hire_date->format('d/m/Y') }}</dd>
                    @if ($employee->termination_date)<dt class="col-sm-5">Baja</dt><dd class="col-sm-7">{{ $employee->termination_date->format('d/m/Y') }}</dd>@endif
                    <dt class="col-sm-5">Departamento</dt><dd class="col-sm-7">{{ $employee->department?->name ?? '—' }}</dd>
                    <dt class="col-sm-5">Puesto</dt><dd class="col-sm-7">{{ $employee->position?->name ?? '—' }}</dd>
                    <dt class="col-sm-5">Supervisor</dt><dd class="col-sm-7">{{ $employee->supervisor?->fullName() ?? '—' }}</dd>
                    <dt class="col-sm-5">Contacto</dt><dd class="col-sm-7">{{ $employee->contact_email ?? '—' }} {{ $employee->phone }}</dd>
                    <dt class="col-sm-5">Cuenta de acceso</dt><dd class="col-sm-7">{{ $employee->user ? $employee->user->email.' ('.$employee->user->roleName()->label().')' : 'Sin cuenta: solo checa' }}</dd>
                    @if ($employee->team->isNotEmpty())<dt class="col-sm-5">Equipo a cargo</dt><dd class="col-sm-7">{{ $employee->team->count() }} empleado(s)</dd>@endif
                </dl>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header">NIP</div>
                <div class="card-body">
                    <p class="mb-2">{{ $employee->nip_must_change ? 'Debe cambiarlo en su primer uso.' : 'Cambiado por el empleado.' }}
                        @if ($employee->nip_locked_until && $employee->nip_locked_until->isFuture()) <span class="badge text-bg-danger">Bloqueado</span>@endif</p>
                    <form method="POST" action="{{ route('admin.employees.nip.reset', $employee) }}" class="d-inline" onsubmit="return confirm('¿Restablecer el NIP? El actual dejará de funcionar.')">@csrf<button class="btn btn-outline-danger btn-sm">Restablecer NIP</button></form>
                    <form method="POST" action="{{ route('admin.employees.nip.unlock', $employee) }}" class="d-inline">@csrf<button class="btn btn-outline-secondary btn-sm">Desbloquear</button></form>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="card"><div class="card-header">Horario</div>
                <div class="card-body">
                    @if ($currentSchedule)<p>Vigente hoy: <strong>{{ $currentSchedule->schedule->name }}</strong></p>
                    @elseif ($employee->status === \App\Enums\EmployeeStatus::Active)<div class="alert alert-warning py-2">Sin horario asignado: puede checar, pero no genera retardos ni faltas.</div>@endif
                    <table class="table table-sm">
                        <thead><tr><th>Horario</th><th>Desde</th><th>Hasta</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($employee->scheduleAssignments as $a)
                            <tr>
                                <td>{{ $a->schedule->name }}</td><td>{{ $a->effective_from->format('d/m/Y') }}</td><td>{{ $a->effective_to?->format('d/m/Y') ?? 'Sin fin' }}</td>
                                <td>@if (! $a->effective_to)
                                    <form method="POST" action="{{ route('admin.assignments.close', [$employee, $a]) }}" class="d-flex gap-2">@csrf @method('PUT')
                                        <input type="date" name="effective_to" value="{{ $today }}" class="form-control form-control-sm" aria-label="Fecha fin"><button class="btn btn-sm btn-outline-secondary">Cerrar</button></form>
                                @endif</td>
                            </tr>
                        @empty <tr><td colspan="4" class="text-muted">Sin asignaciones.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if ($employee->status !== \App\Enums\EmployeeStatus::Terminated)
                    <form method="POST" action="{{ route('admin.assignments.store', $employee) }}" class="row g-2 align-items-end">@csrf
                        <div class="col-md-4"><label class="form-label" for="schedule_id">Asignar horario</label>
                            <select id="schedule_id" name="schedule_id" class="form-select" required>@foreach ($schedules as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                        <div class="col-md-3"><label class="form-label" for="effective_from">Desde</label><input id="effective_from" type="date" name="effective_from" value="{{ $today }}" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label" for="effective_to_new">Hasta (opcional)</label><input id="effective_to_new" type="date" name="effective_to" class="form-control"></div>
                        <div class="col-md-2"><button class="btn btn-primary w-100">Asignar</button></div>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
