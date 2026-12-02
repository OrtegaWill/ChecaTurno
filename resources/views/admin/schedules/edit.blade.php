@extends('layouts.app')
@section('title', 'Editar horario')
@section('heading', 'Editar horario')
@section('content')
    <form method="POST" action="{{ route('admin.schedules.update', $schedule) }}" class="card card-body" novalidate>@csrf @method('PUT')
        @include('admin.schedules._form')
        <div><button class="btn btn-primary">Guardar</button> <a class="btn btn-link" href="{{ route('admin.schedules.index') }}">Cancelar</a></div>
    </form>
@endsection
