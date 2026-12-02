@extends('layouts.guest')
@section('title', 'Demasiadas solicitudes · ChecaTurno')
@section('content')
    <h2 class="h5">Demasiadas solicitudes</h2>
    <p>Espera un momento antes de intentar de nuevo.</p>
    <a class="btn btn-primary w-100" href="{{ url('/') }}">Volver al inicio</a>
@endsection
