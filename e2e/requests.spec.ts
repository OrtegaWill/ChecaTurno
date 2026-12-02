import { expect, test } from '@playwright/test';
import { login, nextWeekday } from './helpers';

// SPEC-07: el empleado solicita vacaciones, el supervisor las aprueba y el saldo baja (CA-VAC-*).
test('solicitud y aprobación de vacaciones', async ({ browser }) => {
    const start = nextWeekday(10);
    const end = nextWeekday(11); // dos días hábiles

    const employeeContext = await browser.newContext();
    const employee = await employeeContext.newPage();
    await login(employee, 'empleado');
    await employee.goto('/mi/vacaciones');
    await employee.getByLabel('Desde').fill(start);
    await employee.getByLabel('Hasta').fill(end);
    await employee.getByLabel('Comentario (opcional)').fill('Viaje familiar E2E');
    await employee.getByRole('button', { name: 'Enviar solicitud' }).click();
    const mine = employee.getByRole('row', { name: /Pendiente/ });
    await expect(mine).toBeVisible();
    await expect(mine.locator('td').nth(1)).toHaveText('2'); // días hábiles solicitados

    const supervisorContext = await browser.newContext();
    const supervisor = await supervisorContext.newPage();
    await login(supervisor, 'supervisor');
    await supervisor.goto('/solicitudes');
    const pending = supervisor.getByRole('row', { name: /Elena/ }).filter({ hasText: 'Viaje familiar E2E' });
    await expect(pending).toBeVisible();
    await pending.getByRole('button', { name: 'Aprobar' }).click();
    await expect(supervisor.getByText('Viaje familiar E2E').first()).toBeVisible();

    // El empleado ve su solicitud aprobada y el movimiento en su saldo.
    await employee.goto('/mi/vacaciones');
    await expect(employee.getByRole('row', { name: /Aprobada/ }).first()).toBeVisible();
    await expect(employee.getByRole('row', { name: /-2/ }).first()).toBeVisible();

    await employeeContext.close();
    await supervisorContext.close();
});
