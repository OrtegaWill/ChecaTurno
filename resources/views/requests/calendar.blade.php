@extends('layouts.app')
@section('title', 'Calendario de vacaciones')
@section('heading', 'Calendario de vacaciones y permisos')
@section('content')
    <div class="d-flex align-items-center gap-3 mb-3">
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('vacation-calendar', ['mes' => $previous]) }}">← Anterior</a>
        <strong class="text-capitalize">{{ $month->locale('es')->translatedFormat('F Y') }}</strong>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('vacation-calendar', ['mes' => $next]) }}">Siguiente →</a>
    </div>
    <div class="table-responsive"><table class="table table-striped align-middle">
        <thead><tr><th style="width:160px">Día</th><th>Ausentes (aprobados)</th></tr></thead>
        <tbody>
        @forelse ($days as $date => $names)
            <tr><td>{{ \Carbon\CarbonImmutable::parse($date)->locale('es')->translatedFormat('D d/m/Y') }}</td><td>{{ implode(' · ', $names) }}</td></tr>
        @empty <tr><td colspan="2" class="text-muted">Nadie está ausente este mes.</td></tr>
        @endforelse
        </tbody></table></div>
@endsection
