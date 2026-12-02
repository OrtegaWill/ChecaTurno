@extends('layouts.guest')
@section('title', 'Sesión expirada · ChecaTurno')
@section('content')
    <h2 class="h5">Sesión expirada</h2>
    <p>Tu sesión expiró. Recarga la página e intenta de nuevo.</p>
    <a class="btn btn-primary w-100" href="{{ url('/') }}">Volver al inicio</a>
@endsection
