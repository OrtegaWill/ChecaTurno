@extends('layouts.app')
@section('title', 'Panel de equipo')
@section('heading', 'Panel de equipo')
@section('content')
    <p class="text-muted">Resumen de tu equipo. Los datos reales se conectan a partir de la Fase 3.</p>
    @include('partials.cards', ['cards' => $cards])
@endsection
