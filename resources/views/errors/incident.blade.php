@extends('layouts.guest')
@section('title', 'Algo salió mal · ChecaTurno')
@section('content')
    <h2 class="h5">Algo salió mal</h2>
    <p>Ocurrió un error inesperado. Ya quedó registrado. Si el problema continúa, avisa a soporte con este identificador:</p>
    <p class="text-center"><code class="fs-5">{{ $incident }}</code></p>
    <a class="btn btn-primary w-100" href="{{ url('/') }}">Volver al inicio</a>
@endsection
