<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Panel') · ChecaTurno</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body>
@php($user = auth()->user())
<nav class="navbar navbar-dark bg-dark d-md-none">
    <div class="container-fluid">
        <span class="navbar-brand">ChecaTurno</span>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuMovil" aria-controls="menuMovil" aria-expanded="false" aria-label="Menú">
            <span class="navbar-toggler-icon"></span>
        </button>
    </div>
    <div class="collapse w-100 px-3 pb-3" id="menuMovil">@include('partials.nav')</div>
</nav>
<div class="container-fluid">
    <div class="row">
        <aside class="col-md-3 col-lg-2 d-none d-md-block bg-dark text-white p-3 ct-sidebar">
            <div class="h5 mb-4">ChecaTurno</div>
            @include('partials.nav')
        </aside>
        <main class="col-md-9 col-lg-10 p-4">
            <header class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0">@yield('heading')</h1>
                <div class="d-flex align-items-center gap-3">
                    <a href="{{ route('account.show') }}" class="text-decoration-none">{{ $user->name }} <span class="badge text-bg-secondary">{{ $user->roleName()->label() }}</span></a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-outline-secondary btn-sm" type="submit">Salir</button>
                    </form>
                </div>
            </header>
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @error('action')
                <div class="alert alert-danger" role="alert">{{ $message }}</div>
            @enderror
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
