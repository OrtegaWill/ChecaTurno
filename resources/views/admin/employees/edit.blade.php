@extends('layouts.app')
@section('title', 'Editar empleado')
@section('heading', 'Editar empleado · '.$employee->fullName())
@section('content')
    <form method="POST" action="{{ route('admin.employees.update', $employee) }}" class="card card-body" novalidate>
        @csrf @method('PUT')
        @include('admin.employees._form')
        <div class="mt-3"><button class="btn btn-primary" type="submit">Guardar cambios</button> <a class="btn btn-link" href="{{ route('admin.employees.show', $employee) }}">Cancelar</a></div>
    </form>
@endsection
