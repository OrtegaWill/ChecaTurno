@extends('layouts.app')
@section('title', 'Incidencia #'.$incident->id)
@section('heading', 'Incidencia #'.$incident->id)
@section('content')
    <div class="card mb-4"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Empleado</dt><dd class="col-sm-9">{{ $incident->employee->fullName() }} (No. {{ $incident->employee->employee_code }})</dd>
            <dt class="col-sm-3">Tipo</dt><dd class="col-sm-9">{{ $incident->type->name }}</dd>
            <dt class="col-sm-3">Fecha laboral</dt><dd class="col-sm-9">{{ $incident->incident_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-3">Origen</dt><dd class="col-sm-9">{{ $incident->source === 'MANUAL' ? 'Manual' : 'Generada por el sistema' }}@if ($incident->creator) por {{ $incident->creator->name }}@endif</dd>
            <dt class="col-sm-3">Descripción</dt><dd class="col-sm-9">{{ $incident->description }}</dd>
            <dt class="col-sm-3">Estado</dt><dd class="col-sm-9"><span class="badge text-bg-{{ $incident->status->badge() }}">{{ $incident->status->label() }}</span></dd>
            @if ($incident->justification_type)
                <dt class="col-sm-3">Justificación</dt><dd class="col-sm-9">{{ $incident->justification_type->label() }}
                    @if ($incident->vacationRequest) · vacaciones del {{ $incident->vacationRequest->start_date->format('d/m/Y') }} al {{ $incident->vacationRequest->end_date->format('d/m/Y') }}@endif
                    @if ($incident->permissionRequest) · permiso #{{ $incident->permissionRequest->id }}@endif
                </dd>
            @endif
            @if ($incident->reviewed_at)
                <dt class="col-sm-3">Revisión</dt><dd class="col-sm-9">{{ $incident->reviewer?->name ?? 'Sistema' }} · {{ \App\Support\CompanyTime::format($incident->reviewed_at) }}<br>{{ $incident->review_comment }}</dd>
            @endif
        </dl>
    </div></div>

    @if ($canReview)
        <div class="row g-3">
            <div class="col-lg-6"><div class="card"><div class="card-header">Justificar</div><div class="card-body">
                <form method="POST" action="{{ route('incidents.justify', $incident) }}">@csrf
                    <label class="form-label" for="justification_type">Motivo</label>
                    <select id="justification_type" name="justification_type" class="form-select mb-2">@foreach ($justifications as $j)<option value="{{ $j->value }}">{{ $j->label() }}</option>@endforeach</select>
                    <label class="form-label" for="comment_j">Comentario (obligatorio)</label>
                    <textarea id="comment_j" name="comment" class="form-control mb-2 @error('comment') is-invalid @enderror" rows="2" maxlength="500" required>{{ old('comment') }}</textarea>
                    @error('comment')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <button class="btn btn-success">Justificar</button>
                </form>
            </div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-header">Rechazar justificación</div><div class="card-body">
                <form method="POST" action="{{ route('incidents.reject', $incident) }}">@csrf
                    <label class="form-label" for="comment_r">Comentario (obligatorio)</label>
                    <textarea id="comment_r" name="comment" class="form-control mb-2" rows="2" maxlength="500" required></textarea>
                    <button class="btn btn-outline-danger">Dejar como injustificada</button>
                </form>
            </div></div></div>
        </div>
    @endif

    <div class="mt-3 d-flex gap-3">
        <a href="{{ route('incidents.index') }}">Volver a la bandeja</a>
        @if ($canCorrect)<a href="{{ route('corrections.day', [$incident->employee_id, $incident->incident_date->toDateString()]) }}">Ver checadas del día y proponer corrección</a>@endif
    </div>
@endsection
