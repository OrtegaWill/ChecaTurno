@extends('layouts.app')
@section('title', 'Nueva incidencia')
@section('heading', 'Nueva incidencia manual')
@section('content')
    <form method="POST" action="{{ route('incidents.store') }}" class="row g-3" style="max-width: 720px">@csrf
        <div class="col-md-6"><label class="form-label" for="employee_id">Empleado</label>
            <select id="employee_id" name="employee_id" class="form-select @error('employee_id') is-invalid @enderror" required><option value="">Elige…</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(old('employee_id') == $e->id)>{{ $e->fullName() }}</option>@endforeach
            </select>@error('employee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="incident_date">Fecha</label><input id="incident_date" type="date" name="incident_date" max="{{ $today }}" value="{{ old('incident_date', $today) }}" class="form-control @error('incident_date') is-invalid @enderror" required>@error('incident_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="incident_type_id">Tipo</label>
            <select id="incident_type_id" name="incident_type_id" class="form-select" required>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="description">Descripción</label><textarea id="description" name="description" rows="3" maxlength="1000" class="form-control @error('description') is-invalid @enderror" required>{{ old('description') }}</textarea>@error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><button class="btn btn-primary">Registrar incidencia</button> <a class="btn btn-link" href="{{ route('incidents.index') }}">Cancelar</a></div>
    </form>
@endsection
