<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'ChecaTurno')</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body>
<main class="container py-5" style="max-width: 460px;">
    <h1 class="h3 text-center mb-4">ChecaTurno</h1>
    <div class="card shadow-sm">
        <div class="card-body p-4">
            @if (session('status'))
                <div class="alert alert-info" role="status">{{ session('status') }}</div>
            @endif
            @yield('content')
        </div>
    </div>
</main>
</body>
</html>
