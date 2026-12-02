@extends('layouts.app')
@section('title', 'Horarios')
@section('heading', 'Horarios')
@section('content')
    <div class="mb-3"><a class="btn btn-primary" href="{{ route('admin.schedules.create') }}">Nuevo horario</a></div>
    <div class="table-responsive"><table class="table table-striped align-middle">
        <thead><tr><th>Nombre</th><th>Días</th><th>Horas/semana</th><th>Tolerancia</th><th>Asignaciones</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($schedules as $s)
            <tr>
                <td>{{ $s->name }}</td>
                <td class="small">@foreach ($s->days as $d){{ substr($d->weekdayLabel(), 0, 3) }} {{ $d->startHm() }}–{{ $d->endHm() }}@if ($d->endsNextDay()) <em>(sig. día)</em>@endif<br>@endforeach</td>
                <td>{{ $s->weeklyHours() }} @if ($s->weeklyHours() > $warningHours)<span class="badge text-bg-warning" title="Revisa la jornada legal vigente">&gt; {{ $warningHours }} h</span>@endif</td>
                <td>{{ $s->late_tolerance_minutes }} min</td>
                <td>{{ $s->assignments_count }}</td>
                <td>{!! $s->is_active ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' !!}</td>
                <td class="text-nowrap"><a href="{{ route('admin.schedules.edit', $s) }}">Editar</a>
                    <form method="POST" action="{{ route('admin.schedules.duplicate', $s) }}" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 ms-2">Duplicar</button></form></td>
            </tr>
        @empty <tr><td colspan="7" class="text-muted">Aún no hay horarios.</td></tr>
        @endforelse
        </tbody></table></div>
@endsection
