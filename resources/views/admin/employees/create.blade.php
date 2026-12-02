@extends('layouts.app')
@section('title', 'Nuevo empleado')
@section('heading', 'Nuevo empleado')
@section('content')
    <form method="POST" action="{{ route('admin.employees.store') }}" class="card card-body" novalidate>
        @csrf
        @include('admin.employees._form')
        <p class="text-muted mt-3">Al guardar se genera un NIP de {{ $nipLength }} dígitos que se muestra una sola vez para entregarlo al empleado.</p>
        <div><button class="btn btn-primary" type="submit">Registrar empleado</button> <a class="btn btn-link" href="{{ route('admin.employees.index') }}">Cancelar</a></div>
    </form>
@endsection
