@extends('layouts.guest')
@section('title', 'Equipo no autorizado · ChecaTurno')
@section('content')
    <h2 class="h5">Equipo no autorizado</h2>
    <p>Esta computadora no está autorizada para registrar asistencia. Pide a un administrador un código de activación.</p>
    <a class="btn btn-primary w-100" href="{{ route('clock.activate') }}">Activar este equipo</a>
@endsection
