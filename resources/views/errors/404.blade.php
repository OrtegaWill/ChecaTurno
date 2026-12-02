@extends('layouts.guest')
@section('title', 'No encontrado · ChecaTurno')
@section('content')
    <h2 class="h5">No encontrado</h2>
    <p>La página que buscas no existe.</p>
    <a class="btn btn-primary w-100" href="{{ url('/') }}">Volver al inicio</a>
@endsection
