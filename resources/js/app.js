import '@popperjs/core';
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

// Cuenta regresiva del código de activación (SPEC-04 §3.1): el elemento lleva la hora de caducidad ISO en data-countdown.
document.querySelectorAll('[data-countdown]').forEach((el) => {
    const expires = new Date(el.dataset.countdown).getTime();
    const tick = () => {
        const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
        el.textContent = left === 0 ? 'Caducado' : `Caduca en ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        if (left === 0) {
            clearInterval(timer);
        }
    };
    const timer = setInterval(tick, 1000);
    tick();
});
