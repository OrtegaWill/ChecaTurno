<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Reloj checador · {{ $branding['system'] }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/clock.js'])
</head>
<body class="ck-body">
<div id="clock-app" class="container-xl py-3" data-time-url="{{ route('clock.time') }}" data-header-url="{{ route('clock.header') }}" data-punch-url="{{ route('clock.punch') }}" data-timezone="{{ \App\Support\CompanyTime::timezone() }}">
    <header class="ck-header rounded-top p-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="h2 fw-bold" id="clock-system">{{ $branding['system'] }}</span>
            <span class="h2 mx-2 opacity-50">|</span><span class="h2 fw-bold" id="clock-company">{{ $branding['company'] }}</span>
            <div class="small">Sistema de Control de Asistencia</div>
        </div>
        <div class="d-flex gap-4">
            <div><div class="fw-semibold" id="clock-location">{{ $branding['location'] }}</div><div class="small">Hora del servidor</div></div>
            <div><div class="fw-semibold" id="clock-date"></div><div class="small" id="clock-week"></div></div>
        </div>
    </header>
    <main class="bg-white rounded-bottom p-4 shadow-sm">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="text-center mb-3">
                    <div class="ck-time" id="clock-time" aria-live="off">--:--:--</div>
                    <div class="text-secondary fs-5">Hora del servidor · México</div>
                </div>
                <form id="punch-form" autocomplete="off" novalidate>
                    <div class="bg-body-tertiary rounded p-3 mb-3">
                        <label class="form-label fw-semibold" for="employee_code">Número de empleado</label>
                        <input id="employee_code" class="form-control form-control-lg mb-3" maxlength="30" inputmode="text" autocomplete="off" autocapitalize="off" placeholder="Ingresa tu número de empleado">
                        <label class="form-label fw-semibold" for="nip">NIP personal</label>
                        <div class="input-group input-group-lg">
                            <input id="nip" type="password" class="form-control" maxlength="{{ $nipLength }}" inputmode="numeric" autocomplete="off" placeholder="Ingresa tu NIP">
                            <button type="button" id="nip-eye" class="btn btn-outline-secondary" aria-label="Mantén pulsado para ver el NIP">👁</button>
                        </div>
                        <div id="nip-change" class="d-none mt-3">
                            <div class="fw-semibold mb-2">Crea tu NIP personal nuevo ({{ $nipLength }} dígitos)</div>
                            <input id="new_nip" type="password" class="form-control form-control-lg mb-2" maxlength="{{ $nipLength }}" inputmode="numeric" autocomplete="off" placeholder="NIP nuevo">
                            <input id="new_nip_confirmation" type="password" class="form-control form-control-lg" maxlength="{{ $nipLength }}" inputmode="numeric" autocomplete="off" placeholder="Repite el NIP nuevo">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        @if ($mealEnabled)
                            <div class="col-6 col-md-3"><button type="button" data-event="ENTRY" class="btn btn-success ck-btn w-100">Entrada</button></div>
                            <div class="col-6 col-md-3"><button type="button" data-event="MEAL_START" class="btn btn-warning ck-btn w-100">Salida a comida</button></div>
                            <div class="col-6 col-md-3"><button type="button" data-event="MEAL_END" class="btn btn-warning ck-btn w-100">Regreso de comida</button></div>
                            <div class="col-6 col-md-3"><button type="button" data-event="EXIT" class="btn btn-danger ck-btn w-100">Salida</button></div>
                        @else
                            <div class="col-6"><button type="button" data-event="ENTRY" class="btn btn-success ck-btn w-100">Registrar entrada</button></div>
                            <div class="col-6"><button type="button" data-event="EXIT" class="btn btn-danger ck-btn w-100">Registrar salida</button></div>
                        @endif
                    </div>
                    <div id="punch-status" class="alert alert-info ck-status mb-0 d-flex align-items-center fs-5" role="status" aria-live="polite">Esperando identificación del empleado…</div>
                </form>
            </div>
            <aside class="col-lg-4">
                <div class="border rounded p-3 h-100">
                    <h2 class="h4">Instrucciones</h2>
                    <ol class="fs-5">
                        <li>Ingresa tu número de empleado.</li>
                        <li>Captura tu NIP personal.</li>
                        <li>Selecciona el tipo de movimiento (entrada o salida).</li>
                        <li>Espera la confirmación en pantalla.</li>
                    </ol>
                    <hr>
                    <div class="small text-secondary"><strong>Tu información está protegida</strong><br>Sistema seguro y confiable · Equipo autorizado</div>
                </div>
            </aside>
        </div>
    </main>
</div>
</body>
</html>
