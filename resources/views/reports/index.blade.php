@extends('layouts.app')
@section('title', 'Reportes')
@section('heading', 'Reportes')
@section('content')
    <p class="text-muted">El periodo por omisión es la semana actual (lunes a domingo); en cada reporte puedes cambiar las fechas y filtrar. @cannot('payroll.export')Solo ves a tu equipo.@endcannot</p>
    <div class="row g-3">
        @foreach ($reports as $key => $report)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h2 class="h5">{{ $report['label'] }}</h2>
                        <p class="card-text text-muted">{{ $report['description'] }}</p>
                        <a class="btn btn-primary" href="{{ route('reports.show', $key) }}">Abrir</a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
