@extends('layouts.guest')
@section('title', 'Sin permiso · ChecaTurno')
@section('content')
    <h2 class="h5">Sin permiso</h2>
    <p>No tienes permiso para ver esta página.</p>
    <a class="btn btn-primary w-100" href="{{ url('/') }}">Volver al inicio</a>
@endsection
