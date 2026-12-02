@extends('layouts.app')
@section('title', 'Empleado')
@section('heading', $employee->employee_code.' · '.$employee->fullName())
@section('content')
    <div class="card" style="max-width: 640px;"><dl class="row card-body mb-0">
        <dt class="col-sm-4">Estado</dt><dd class="col-sm-8"><span class="badge text-bg-{{ $employee->status->badge() }}">{{ $employee->status->label() }}</span></dd>
        <dt class="col-sm-4">Departamento</dt><dd class="col-sm-8">{{ $employee->department?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Puesto</dt><dd class="col-sm-8">{{ $employee->position?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Horario hoy</dt><dd class="col-sm-8">{{ $currentSchedule?->schedule->name ?? 'Sin horario asignado' }}</dd>
    </dl></div>
    <a class="btn btn-link" href="{{ route('team.employees.index') }}">Volver</a>
@endsection
