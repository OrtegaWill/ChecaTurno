@extends('layouts.app')
@section('title', $table->title)
@section('heading', $table->title)
@section('content')
    <form method="GET" class="row g-2 mb-3 align-items-end">
        <div class="col-md-2"><label class="form-label" for="desde">Desde</label><input id="desde" type="date" name="desde" value="{{ $filters->from }}" class="form-control"></div>
        <div class="col-md-2"><label class="form-label" for="hasta">Hasta</label><input id="hasta" type="date" name="hasta" value="{{ $filters->to }}" class="form-control"></div>
        @if (! $own)
            <div class="col-md-3"><label class="form-label" for="empleado">Empleado</label>
                <select id="empleado" name="empleado" class="form-select"><option value="">Todos</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}" @selected($filters->employeeId === $e->id)>{{ $e->fullName() }}</option>@endforeach
                </select></div>
            @if ($departments->isNotEmpty())
                <div class="col-md-2"><label class="form-label" for="departamento">Departamento</label>
                    <select id="departamento" name="departamento" class="form-select"><option value="">Todos</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected($filters->departmentId === $d->id)>{{ $d->name }}</option>@endforeach
                    </select></div>
            @endif
            @if ($supervisors->isNotEmpty())
                <div class="col-md-3"><label class="form-label" for="supervisor">Supervisor</label>
                    <select id="supervisor" name="supervisor" class="form-select"><option value="">Todos</option>
                        @foreach ($supervisors as $s)<option value="{{ $s->id }}" @selected($filters->supervisorId === $s->id)>{{ $s->fullName() }}</option>@endforeach
                    </select></div>
            @endif
            @if ($statuses !== [])
                <div class="col-md-2"><label class="form-label" for="estatus">Estatus</label>
                    <select id="estatus" name="estatus" class="form-select"><option value="">Todos</option>
                        @foreach ($statuses as $value => $label)<option value="{{ $value }}" @selected($filters->status === $value)>{{ $label }}</option>@endforeach
                    </select></div>
            @endif
        @endif
        <div class="col-auto"><button class="btn btn-outline-primary">Filtrar</button></div>
    </form>
    @error('desde')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @error('hasta')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

    @foreach ($exported as $item)
        <div class="alert alert-warning" role="alert">
            <strong>Este periodo ya fue exportado.</strong>
            Prenómina del {{ $item['export']->period_start->format('d/m/Y') }} al {{ $item['export']->period_end->format('d/m/Y') }},
            {{ strtolower($item['export']->format) }} el {{ \App\Support\CompanyTime::format($item['export']->exported_at) }}
            por {{ $item['export']->user->name }} ({{ count($item['export']->employee_ids) }} empleados).
            @if ($item['corrections'] > 0)
                Desde entonces se {{ $item['corrections'] === 1 ? 'aprobó 1 corrección' : 'aprobaron '.$item['corrections'].' correcciones' }} dentro de ese periodo: el archivo anterior ya no refleja los datos vigentes.
            @endif
        </div>
    @endforeach
    @foreach ($table->notices as $notice)
        <div class="alert alert-warning" role="alert">{{ $notice }}</div>
    @endforeach

    <p class="text-muted">Periodo: {{ $filters->periodLabel() }} · {{ count($table->rows) }} {{ count($table->rows) === 1 ? 'fila' : 'filas' }}</p>
    @if ($canExport)
        <form method="POST" action="{{ route('reports.export', $key) }}" class="mb-3 d-flex gap-2">
            @csrf
            @foreach ($filters->toQuery() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <button class="btn btn-success" name="formato" value="xlsx">Exportar a Excel</button>
            <button class="btn btn-outline-secondary" name="formato" value="pdf">Exportar a PDF</button>
        </form>
    @endif

    <div class="table-responsive"><table class="table table-striped table-sm align-middle">
        <thead><tr>@foreach ($table->columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($table->rows as $i => $row)
            <tr>
                @foreach ($row as $c => $cell)
                    <td>
                        @if ($c === count($row) - 1 && isset($table->links[$i]))
                            {{ $cell }} <a href="{{ $table->links[$i] }}" title="Ver la checada original y la corrección">ver detalle</a>
                        @else{{ $cell }}@endif
                    </td>
                @endforeach
            </tr>
        @empty <tr><td colspan="{{ count($table->columns) }}" class="text-muted">No hay datos con esos filtros.</td></tr>
        @endforelse
        </tbody></table></div>
    @if ($table->notes !== [])
        <ul class="small text-muted">@foreach ($table->notes as $note)<li>{{ $note }}</li>@endforeach</ul>
    @endif
@endsection
