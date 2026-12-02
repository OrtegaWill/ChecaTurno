<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reloj checador · {{ $branding['system'] }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="bg-dark text-white">
<main class="container text-center py-5">
    <div class="text-uppercase text-secondary" id="clock-system">{{ $branding['system'] }}</div>
    <h1 class="display-5" id="clock-company">{{ $branding['company'] }}</h1>
    <div class="fs-4 text-secondary" id="clock-location">{{ $branding['location'] }}</div>
    <p class="mt-5 text-secondary">La captura de entradas y salidas se habilita en la Fase 5.</p>
</main>
<script>
    // RF-CFG-01: resincroniza el encabezado cada 5 minutos con el reloj abierto.
    setInterval(function () {
        fetch('{{ route('clock.header') }}', {headers: {'Accept': 'application/json'}, cache: 'no-store'})
            .then(function (r) { return r.json(); })
            .then(function (b) {
                document.getElementById('clock-company').textContent = b.company;
                document.getElementById('clock-location').textContent = b.location;
            })
            .catch(function () {});
    }, 300000);
</script>
</body>
</html>
