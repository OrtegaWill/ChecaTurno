@extends('layouts.app')
@section('title', 'Panel de equipo')
@section('heading', 'Panel de equipo')
@section('content')
    <p class="text-muted">Tu equipo: {{ $teamSize }} empleado(s) activo(s). <a href="{{ route('team.employees.index') }}">Ver equipo</a></p>
    @foreach ($alerts as $alert)
        <div class="alert alert-warning">{{ $alert }}</div>
    @endforeach
    @include('partials.cards', ['cards' => $cards])
@endsection
