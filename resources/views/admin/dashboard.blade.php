@extends('layouts.app')
@section('title', 'Panel administrativo')
@section('heading', 'Panel administrativo')
@section('content')
    @include('partials.cards', ['cards' => $cards])

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Alertas</div>
                <ul class="list-group list-group-flush">
                    @forelse ($alerts as $alert)
                        <li class="list-group-item">{{ $alert }}</li>
                    @empty
                        <li class="list-group-item text-muted">Sin alertas.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between">Últimos eventos de seguridad <a href="{{ route('admin.security-events.index') }}">Ver todos</a></div>
                <ul class="list-group list-group-flush">
                    @forelse ($recentSecurityEvents as $event)
                        <li class="list-group-item small">{{ $event->event_type }} · {{ \App\Support\CompanyTime::format($event->created_at) }}</li>
                    @empty
                        <li class="list-group-item text-muted">Sin eventos.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
