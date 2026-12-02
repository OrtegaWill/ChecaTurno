@extends('layouts.app')
@section('title', 'Saldos de vacaciones')
@section('heading', 'Saldos de vacaciones')
@section('content')
    <form method="GET" class="d-flex gap-2 align-items-end mb-3"><div><label class="form-label" for="anio">Año</label><input id="anio" type="number" name="anio" value="{{ $year }}" class="form-control" style="width:110px"></div><button class="btn btn-outline-secondary">Ver</button></form>
    <p class="text-muted small">Captura saldos conformes a la ley (art. 76 LFT) o a lo pactado; ChecaTurno no los calcula. Todo cambio deja un movimiento con descripción.</p>
    <div class="table-responsive"><table class="table table-striped align-middle">
        <thead><tr><th>No.</th><th>Empleado</th><th>Saldo {{ $year }}</th><th></th></tr></thead>
        <tbody>
        @foreach ($employees as $e)
            <tr><td>{{ $e->employee_code }}</td><td>{{ $e->fullName() }}</td><td>{{ rtrim(rtrim(number_format((float) ($balances[$e->id] ?? 0), 2), '0'), '.') ?: '0' }}</td><td><a href="{{ route('admin.balances.show', [$e, 'anio' => $year]) }}">Ajustar y ver movimientos</a></td></tr>
        @endforeach
        </tbody></table></div>
@endsection
