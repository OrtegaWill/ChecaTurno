import { defineConfig, devices } from '@playwright/test';
import { resolve } from 'node:path';

const port = Number(process.env.E2E_PORT ?? 8000);
// «localhost» y no 127.0.0.1: la cookie del equipo autorizado es Secure y Chromium solo la acepta en http://localhost.
const baseURL = `http://localhost:${port}`;

// Laravel lee estas variables antes que el .env. Sin DB_CONNECTION (uso local) se crea un SQLite desechable;
// en el CI llegan las variables de MySQL del job.
export const e2eEnv: Record<string, string> = {
    APP_ENV: 'e2e',
    APP_DEBUG: 'false',
    APP_URL: baseURL,
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    LOG_CHANNEL: 'single',
    BCRYPT_ROUNDS: '4',
    ...(process.env.DB_CONNECTION
        ? {}
        : { DB_CONNECTION: 'sqlite', DB_DATABASE: resolve('database/e2e.sqlite') }),
};

export default defineConfig({
    testDir: './e2e',
    // Un solo proceso: todas las pruebas comparten la base sembrada por global-setup.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    // Un reintento absorbe una falla aislada de infraestructura; la traza solo se guarda en ese reintento.
    retries: process.env.CI ? 1 : 0,
    timeout: 30_000,
    expect: { timeout: 7_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    globalSetup: './e2e/global-setup.ts',
    use: {
        baseURL,
        locale: 'es-MX',
        timezoneId: 'America/Mexico_City',
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: `php artisan serve --host=localhost --port=${port} --no-reload`,
        url: `${baseURL}/entrar`,
        reuseExistingServer: false,
        timeout: 60_000,
        env: { ...process.env, ...e2eEnv, PHP_CLI_SERVER_WORKERS: '4' } as Record<string, string>,
    },
});
