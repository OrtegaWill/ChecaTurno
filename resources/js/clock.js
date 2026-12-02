import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

const root = document.getElementById('clock-app');

if (root) {
    const urls = { time: root.dataset.timeUrl, header: root.dataset.headerUrl, punch: root.dataset.punchUrl };
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const $ = (id) => document.getElementById(id);
    const form = $('punch-form');
    const status = $('punch-status');
    let timezone = root.dataset.timezone;
    let base = Date.now();
    let mono = performance.now();
    let requestId = crypto.randomUUID();
    let busy = false;
    let idleTimer = null;
    let resetTimer = null;

    // RF-CHK-02: hora del servidor; el reloj avanza con el contador monotónico del navegador.
    const sync = async () => {
        try {
            const data = await (await fetch(urls.time, { headers: { Accept: 'application/json' }, cache: 'no-store' })).json();
            base = Date.parse(data.utc);
            mono = performance.now();
            timezone = data.timezone;
            $('clock-week').textContent = `Semana ${data.iso_week}`;
        } catch (e) { /* se reintenta en la siguiente sincronización */ }
    };
    const tick = () => {
        const now = new Date(base + (performance.now() - mono));
        $('clock-time').textContent = new Intl.DateTimeFormat('es-MX', { timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).format(now);
        const date = new Intl.DateTimeFormat('es-MX', { timeZone: timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(now);
        $('clock-date').textContent = date.charAt(0).toUpperCase() + date.slice(1);
    };
    sync();
    tick();
    setInterval(tick, 250);
    setInterval(sync, 300000);

    // RF-CFG-01 / RF-CHK-03: encabezado al día sin recargar.
    setInterval(() => {
        fetch(urls.header, { headers: { Accept: 'application/json' }, cache: 'no-store' }).then((r) => r.json()).then((b) => {
            $('clock-company').textContent = b.company;
            $('clock-location').textContent = b.location;
        }).catch(() => {});
    }, 300000);

    const show = (kind, text) => {
        status.className = `alert alert-${kind} ck-status mb-0 d-flex align-items-center fs-5`;
        status.textContent = text;
    };
    const buttons = () => form.querySelectorAll('button[data-event]');
    const clearForm = () => {
        form.reset();
        $('nip-change').classList.add('d-none');
        requestId = crypto.randomUUID();
        show('info', 'Esperando identificación del empleado…');
        $('employee_code').focus();
    };
    // RF-CHK-14: 30 s con datos escritos y sin enviar limpian la pantalla.
    const armIdle = () => {
        clearTimeout(idleTimer);
        idleTimer = setTimeout(() => { if (!busy) { clearForm(); } }, 30000);
    };
    form.addEventListener('input', armIdle);

    // El ojo muestra el NIP solo mientras se mantiene pulsado.
    const eye = $('nip-eye');
    const reveal = (on) => { $('nip').type = on ? 'text' : 'password'; };
    ['mousedown', 'touchstart'].forEach((e) => eye.addEventListener(e, () => reveal(true)));
    ['mouseup', 'mouseleave', 'touchend'].forEach((e) => eye.addEventListener(e, () => reveal(false)));

    const send = async (event) => {
        if (busy) { return; }
        busy = true;
        buttons().forEach((b) => { b.disabled = true; });
        const body = { employee_code: $('employee_code').value.trim(), nip: $('nip').value, event, request_id: requestId };
        if (!$('nip-change').classList.contains('d-none')) {
            body.new_nip = $('new_nip').value;
            body.new_nip_confirmation = $('new_nip_confirmation').value;
        }
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000); // RF-CHK-12
        try {
            const response = await fetch(urls.punch, {
                method: 'POST', signal: controller.signal, cache: 'no-store',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            });
            const data = await response.json().catch(() => ({ message: 'Ocurrió un error. Inténtalo de nuevo.' }));
            if (response.ok && data.status === 'ok') {
                show(data.late ? 'warning' : 'success', data.message);
                clearTimeout(resetTimer);
                resetTimer = setTimeout(clearForm, 5000); // RF-CHK-07
            } else if (data.reason === 'nip_change_required' || data.reason === 'nip_invalid') {
                $('nip-change').classList.remove('d-none');
                $('new_nip').focus();
                show(data.reason === 'nip_invalid' ? 'danger' : 'warning', data.message);
            } else {
                show('danger', data.message || 'No se pudo registrar.');
            }
        } catch (e) {
            show('danger', 'No hubo respuesta del servidor. Inténtalo de nuevo.');
        } finally {
            clearTimeout(timeout);
            busy = false;
            buttons().forEach((b) => { b.disabled = false; });
            armIdle();
        }
    };
    buttons().forEach((b) => b.addEventListener('click', () => send(b.dataset.event)));
    form.addEventListener('submit', (e) => e.preventDefault());
    $('employee_code').focus();
}
