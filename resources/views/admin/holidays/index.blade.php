@extends('layouts.app')
@section('title', 'Días festivos')
@section('heading', 'Días festivos')
@section('content')
    <div class="d-flex flex-wrap gap-3 mb-3 align-items-end">
        <form method="GET" class="d-flex gap-2 align-items-end"><div><label class="form-label" for="year">Año</label><input id="year" type="number" name="year" value="{{ $year }}" class="form-control" style="width:110px"></div><button class="btn btn-outline-secondary">Ver</button></form>
        <form method="POST" action="{{ route('admin.holidays.seed') }}">@csrf<input type="hidden" name="year" value="{{ $year }}"><button class="btn btn-outline-primary">Sembrar festivos obligatorios {{ $year }}</button></form>
    </div>
    <p class="text-muted small">Art. 74 LFT como punto de partida; confírmalo con tu asesoría. En un festivo no se generan faltas ni retardos.</p>
    <form method="POST" action="{{ route('admin.holidays.store') }}" class="row g-2 mb-4">@csrf
        <div class="col-md-3"><input type="date" name="holiday_date" value="{{ old('holiday_date') }}" class="form-control @error('holiday_date') is-invalid @enderror" aria-label="Fecha" required>@error('holiday_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><input name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" placeholder="Nombre" aria-label="Nombre" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-2 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_paid" id="is_paid" value="1" checked><label class="form-check-label" for="is_paid">Pagado</label></div></div>
        <div class="col-md-2"><button class="btn btn-primary">Agregar</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Fecha</th><th>Nombre</th><th>Pagado</th><th></th></tr></thead>
        <tbody>
        @forelse ($holidays as $h)
            <tr>
                <form method="POST" action="{{ route('admin.holidays.update', $h) }}" id="h{{ $h->id }}">@csrf @method('PUT')</form>
                <td><input form="h{{ $h->id }}" type="date" name="holiday_date" value="{{ $h->holiday_date->toDateString() }}" class="form-control form-control-sm" aria-label="Fecha"></td>
                <td><input form="h{{ $h->id }}" name="name" value="{{ $h->name }}" class="form-control form-control-sm" aria-label="Nombre"></td>
                <td><input form="h{{ $h->id }}" type="checkbox" name="is_paid" value="1" class="form-check-input" @checked($h->is_paid) aria-label="Pagado"></td>
                <td class="text-nowrap"><button form="h{{ $h->id }}" class="btn btn-sm btn-outline-primary">Guardar</button>
                    <form method="POST" action="{{ route('admin.holidays.destroy', $h) }}" class="d-inline" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Eliminar</button></form></td>
            </tr>
        @empty <tr><td colspan="4" class="text-muted">Sin festivos en {{ $year }}.</td></tr>
        @endforelse
        </tbody></table></div>
@endsection
