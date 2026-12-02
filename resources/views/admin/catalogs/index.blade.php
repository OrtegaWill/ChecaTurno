@extends('layouts.app')
@section('title', $cfg['plural'])
@section('heading', $cfg['plural'])
@section('content')
    @error('name')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <form method="POST" action="{{ route('admin.catalogs.store', $type) }}" class="row g-2 mb-4">@csrf
        <div class="col-md-4"><input name="name" class="form-control" placeholder="Nombre del {{ $cfg['singular'] }}" aria-label="Nombre" required maxlength="100"></div>
        <div class="col-md-5"><input name="description" class="form-control" placeholder="Descripción (opcional)" aria-label="Descripción" maxlength="255"></div>
        <div class="col-md-3"><button class="btn btn-primary">Agregar</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Nombre</th><th>Descripción</th><th>Empleados</th><th>Activo</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            <tr>
                <form method="POST" action="{{ route('admin.catalogs.update', [$type, $item->id]) }}" id="f{{ $item->id }}">@csrf @method('PUT')</form>
                <td><input form="f{{ $item->id }}" name="name" value="{{ $item->name }}" class="form-control form-control-sm" aria-label="Nombre" required></td>
                <td><input form="f{{ $item->id }}" name="description" value="{{ $item->description }}" class="form-control form-control-sm" aria-label="Descripción"></td>
                <td>{{ $item->employees_count }}</td>
                <td><input form="f{{ $item->id }}" type="checkbox" name="is_active" value="1" class="form-check-input" @checked($item->is_active) aria-label="Activo"></td>
                <td class="text-nowrap"><button form="f{{ $item->id }}" class="btn btn-sm btn-outline-primary">Guardar</button>
                    @if ($item->employees_count === 0)
                        <form method="POST" action="{{ route('admin.catalogs.destroy', [$type, $item->id]) }}" class="d-inline" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Eliminar</button></form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody></table></div>
@endsection
