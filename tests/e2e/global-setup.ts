import { execFileSync, execSync } from 'node:child_process';
import { existsSync, rmSync, writeFileSync } from 'node:fs';

/**
 * Build the end-to-end database before the browser starts.
 *
 * A separate SQLite file, dropped and reseeded on every run, so a flow that
 * cancels an order or spends points cannot leave the development database in a
 * state the next run depends on.
 */
const DATABASE = 'database/e2e.sqlite';

function artisan(args: string[]): void {
    execFileSync('php', ['artisan', ...args], {
        stdio: 'inherit',
        env: {
            ...process.env,
            APP_ENV: 'testing',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: DATABASE,
            CACHE_STORE: 'file',
            QUEUE_CONNECTION: 'sync',
            BROADCAST_CONNECTION: 'null',
        },
    });
}

export default function globalSetup(): void {
    /*
     * Build the assets first.
     *
     * Tailwind only emits the classes it finds at build time, so a stale bundle
     * means a class added since the last build simply does not exist — the
     * desktop rail silently stays `hidden`, and the failures look like broken
     * tests rather than a missing build step.
     */
    execSync('npm run build', { stdio: 'inherit' });

    if (existsSync(DATABASE)) {
        rmSync(DATABASE);
    }

    writeFileSync(DATABASE, '');

    artisan(['migrate', '--force']);

    /*
     * `E2ESeeder`, not the default `DatabaseSeeder`.
     *
     * The default seed ships only the read-only demo accounts, so nothing on
     * the public deployment has a known password and write access. These tests
     * create orders, accept them and spend points, so they need the real
     * accounts in `tests/e2e/helpers.ts` — which is what E2ESeeder builds.
     */
    artisan(['db:seed', '--class=E2ESeeder', '--force']);
    artisan(['config:clear']);
}
