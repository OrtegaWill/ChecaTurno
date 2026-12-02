import { expect, type Page } from '@playwright/test';

// Mismas credenciales que database/seeders/E2eSeeder.php.
export const PASSWORD = 'Clave-E2E-2026!';
export const NIP = '482916';
export const EMPLOYEE_CODE = 'E100';

export type Role = 'admin' | 'supervisor' | 'empleado';

export async function login(page: Page, role: Role): Promise<void> {
    await page.goto('/entrar');
    await page.getByLabel('Correo electrónico').fill(`${role}@e2e.test`);
    await page.getByLabel('Contraseña').fill(PASSWORD);
    await page.getByRole('button', { name: 'Entrar' }).click();
    await expect(page).not.toHaveURL(/\/entrar/);
}

/** Fecha `Y-m-d` en la zona de la empresa, desplazada `days` días. */
export function localDate(days = 0): string {
    const date = new Date(Date.now() + days * 86_400_000);
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Mexico_City' }).format(date);
}

/** Próximo día de lunes a viernes (a partir de mañana) más `skip` días hábiles. */
export function nextWeekday(skip = 0): string {
    let offset = 1;
    let remaining = skip;
    for (;;) {
        const date = localDate(offset);
        const weekday = new Date(`${date}T12:00:00Z`).getUTCDay();
        if (weekday !== 0 && weekday !== 6) {
            if (remaining === 0) {
                return date;
            }
            remaining -= 1;
        }
        offset += 1;
    }
}
