@extends('layouts.app')
@section('title', 'Nuevo horario')
@section('heading', 'Nuevo horario')
@section('content')
    <form method="POST" action="{{ route('admin.schedules.store') }}" class="card card-body" novalidate>@csrf
        @include('admin.schedules._form')
        <div><button class="btn btn-primary">Crear horario</button> <a class="btn btn-link" href="{{ route('admin.schedules.index') }}">Cancelar</a></div>
    </form>
@endsection
