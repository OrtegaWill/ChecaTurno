import { expect, test } from '@playwright/test';
import { localDate, login } from './helpers';

// SPEC-06 §7 (RN-COR-01/02): el supervisor propone, el administrador aprueba y la checada original no se toca.
test('corrección de una checada omitida: propone el supervisor y aprueba el administrador', async ({ browser }) => {
    const date = localDate(-3);

    const supervisorContext = await browser.newContext();
    const supervisor = await supervisorContext.newPage();
    await login(supervisor, 'supervisor');
    await supervisor.goto('/correcciones');
    await supervisor.getByLabel('Empleado').selectOption({ label: 'Elena Empleada Prueba' });
    await supervisor.getByLabel('Fecha laboral').fill(date);
    await supervisor.getByRole('button', { name: 'Ver checadas del día' }).click();
    await expect(supervisor.getByText('Sin checadas en esta fecha laboral.')).toBeVisible();

    await supervisor.getByLabel('Tipo').selectOption('MANUAL_ENTRY');
    await supervisor.getByLabel('Evento nuevo').selectOption('ENTRY');
    await supervisor.getByLabel('Hora local nueva').fill(`${date}T09:00`);
    await supervisor.getByLabel(/Motivo/).fill('Olvidó checar entrada (prueba E2E)');
    await supervisor.getByRole('button', { name: 'Proponer corrección' }).click();
    await expect(supervisor.getByText('Pendiente').first()).toBeVisible();

    // Mientras está pendiente no cambia los reportes ni crea checadas.
    await expect(supervisor.getByText('Sin checadas en esta fecha laboral.')).toBeVisible();

    const adminContext = await browser.newContext();
    const admin = await adminContext.newPage();
    await login(admin, 'admin');
    await admin.goto('/correcciones');
    const row = admin.getByRole('row', { name: /Olvidó checar entrada/ });
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Aprobar' }).click();

    // La corrección crea una checada nueva con origen «Corrección», con autor y motivo en el historial.
    await admin.goto('/correcciones');
    await expect(admin.getByRole('row', { name: /Olvidó checar entrada/ })).toContainText('Aprobada');
    await admin.getByLabel('Empleado').selectOption({ label: 'Elena Empleada Prueba' });
    await admin.getByLabel('Fecha laboral').fill(date);
    await admin.getByRole('button', { name: 'Ver checadas del día' }).click();
    await expect(admin.getByRole('row', { name: /Entrada/ }).first()).toContainText('Corrección');

    await supervisorContext.close();
    await adminContext.close();
});
