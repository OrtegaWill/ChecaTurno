import { expect, test } from '@playwright/test';
import { login } from './helpers';

// SPEC-08 (RN-REP-04): la exportación entrega un archivo y deja rastro en auditoría.
test('el administrador exporta un reporte a Excel y queda en auditoría', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/reportes/asistencia');
    await expect(page.getByRole('heading', { name: /Asistencia semanal/ })).toBeVisible();

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'Exportar a Excel' }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/\.xlsx$/);
    const path = await download.path();
    expect(path).toBeTruthy();
    const { statSync, readFileSync } = await import('node:fs');
    expect(statSync(path as string).size).toBeGreaterThan(1000);
    expect(readFileSync(path as string).subarray(0, 2).toString()).toBe('PK'); // un .xlsx es un zip

    await page.goto('/admin/auditoria');
    await expect(page.getByText(/Exportación de Asistencia semanal/).first()).toBeVisible();
});

test('el empleado no ve reportes de otros ni puede exportar', async ({ page }) => {
    await login(page, 'empleado');
    const response = await page.goto('/reportes');
    expect(response?.status()).toBe(403);
    await page.goto('/mi/registros');
    await expect(page.getByRole('button', { name: /Exportar/ })).toHaveCount(0);
});
