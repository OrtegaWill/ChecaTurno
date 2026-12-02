import { expect, test } from '@playwright/test';
import { EMPLOYEE_CODE, NIP, login } from './helpers';

// RF-DEV-02/03 (activar equipo), RF-CHK (checar con NIP), CA-DEV-*: flujo del reloj de punta a punta.
test.describe('Reloj checador', () => {
    test('un navegador sin activar no puede usar el reloj', async ({ page }) => {
        await page.goto('/reloj');
        await expect(page.locator('#punch-form')).toHaveCount(0);
        await expect(page.getByText(/no está autorizad|activa|autoriza/i).first()).toBeVisible();
    });

    test('el administrador activa un equipo y el empleado checa con su NIP', async ({ browser }) => {
        // 1. El administrador da de alta el equipo y obtiene el código (se muestra una sola vez).
        const adminContext = await browser.newContext();
        const admin = await adminContext.newPage();
        await login(admin, 'admin');
        await admin.goto('/admin/computadoras');
        await admin.getByLabel('Alias').fill('Recepción E2E');
        await admin.getByRole('button', { name: 'Agregar equipo y generar código' }).click();
        const code = (await admin.locator('#activation-code').innerText()).trim();
        expect(code).not.toBe('');

        // 2. La computadora destino (contexto limpio, sin sesión) canjea el código.
        const clockContext = await browser.newContext();
        const clock = await clockContext.newPage();
        await clock.goto('/reloj/activar');
        await clock.getByLabel(/código/i).fill(code);
        await clock.getByRole('button', { name: /activar/i }).click();
        await expect(clock).toHaveURL(/\/reloj$/);
        await expect(clock.locator('#punch-form')).toBeVisible();

        // 3. El código es de un solo uso.
        const other = await (await browser.newContext()).newPage();
        await other.goto('/reloj/activar');
        await other.getByLabel(/código/i).fill(code);
        await other.getByRole('button', { name: /activar/i }).click();
        await expect(other.getByText('Código no válido o vencido.')).toBeVisible();

        // 4. Un NIP incorrecto no revela si el empleado existe y no registra nada.
        await clock.locator('#employee_code').fill(EMPLOYEE_CODE);
        await clock.locator('#nip').fill('000001');
        await clock.getByRole('button', { name: 'Registrar entrada' }).click();
        await expect(clock.locator('#punch-status')).toHaveClass(/alert-danger/);

        // 5. Con el NIP correcto la entrada queda registrada con la hora del servidor.
        await clock.locator('#nip').fill(NIP);
        await clock.getByRole('button', { name: 'Registrar entrada' }).click();
        await expect(clock.locator('#punch-status')).toHaveClass(/alert-(success|warning)/);
        await expect(clock.locator('#punch-status')).toContainText('Elena');

        // 6. La pantalla se limpia sola a los 5 s (RF-CHK-07); se espera ese reinicio antes de la siguiente checada.
        await expect(clock.locator('#punch-status')).toHaveClass(/alert-info/, { timeout: 10_000 });

        // 7. Una segunda checada inmediata se rechaza (intervalo mínimo / secuencia válida).
        await clock.locator('#employee_code').fill(EMPLOYEE_CODE);
        await clock.locator('#nip').fill(NIP);
        await clock.getByRole('button', { name: 'Registrar salida' }).click();
        await expect(clock.locator('#punch-status')).toHaveClass(/alert-danger/);

        // 8. El equipo aparece como activo en el panel del administrador.
        await admin.goto('/admin/computadoras');
        await expect(admin.getByRole('row', { name: /Recepción E2E/ })).toContainText('Activ');

        await adminContext.close();
        await clockContext.close();
    });
});
