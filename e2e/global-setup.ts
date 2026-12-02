import { execFileSync } from 'node:child_process';
import { e2eEnv } from '../playwright.config';

// Reinicia la base con datos conocidos antes de cada corrida. Se niega a tocar una base que no sea desechable.
export default function globalSetup(): void {
    const connection = e2eEnv.DB_CONNECTION ?? process.env.DB_CONNECTION ?? '';
    const database = e2eEnv.DB_DATABASE ?? process.env.DB_DATABASE ?? '';

    if (connection === 'sqlite' ? !database.endsWith('e2e.sqlite') : !/(test|e2e)/i.test(database)) {
        throw new Error(`E2E: la base «${database}» no parece desechable (debe contener «test» o «e2e»). No se reinicia.`);
    }

    if (connection === 'sqlite') {
        execFileSync('touch', [database]);
    }

    execFileSync('php', ['artisan', 'migrate:fresh', '--force', '--seed', '--seeder=E2eSeeder'], {
        env: { ...process.env, ...e2eEnv },
        stdio: 'inherit',
    });
}
