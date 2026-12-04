import { defineConfig, devices } from '@playwright/test';

/**
 * Phase 3 — end-to-end coverage of the three flows that matter.
 *
 * The PHPUnit suite proves the server does the right thing. These prove the
 * screens a person actually uses still work: the forms submit, the maps load,
 * the drawer opens, the handover can be completed in a browser.
 *
 * Playwright drives a real `artisan serve` against a throwaway SQLite file, so
 * a run never touches the database being used for development.
 */
export default defineConfig({
    testDir: './tests/e2e',
    // One worker: the suite shares one seeded database and the flows change it.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : [['list']],
    timeout: 30_000,
    expect: { timeout: 7_500 },

    // The screenshot capture lives alongside the tests but is not one: it is
    // run deliberately with `npm run screenshots`.
    grepInvert: process.env.CAPTURE ? undefined : /@capture/,

    use: {
        baseURL: process.env.APP_URL ?? 'http://127.0.0.1:8111',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // Geolocation is asked for by the driver's map; granting it keeps the
        // browser from blocking on a permission prompt.
        permissions: ['geolocation'],
        geolocation: { latitude: 33.8938, longitude: 35.5018 },
        locale: 'en-GB',
        timezoneId: 'Asia/Beirut',
    },

    projects: [
        {
            name: 'desktop',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 900 } },
            // The responsive spec asserts phone-only behaviour, so it belongs
            // to the mobile project alone.
            testIgnore: /responsive\.spec\.ts/,
        },
        {
            // The mobile project exists for the drawer and the stacked tables —
            // the two parts of the redesign that only appear at this width.
            name: 'mobile',
            use: { ...devices['Pixel 7'] },
            testMatch: /responsive\.spec\.ts/,
        },
    ],

    webServer: {
        // php -S writes an access log line per request to stderr, which buries
        // the test output. It is kept on disk instead of discarded.
        command: 'php -S 127.0.0.1:8111 -t public 2>storage/logs/e2e-server.log',
        url: 'http://127.0.0.1:8111/login',
        /*
         * Never reuse a server between runs. globalSetup deletes and rebuilds
         * database/e2e.sqlite, and a server left over from the previous run
         * still holds the old file open — so it reads and writes an unlinked
         * inode while the tests expect the fresh one. The failures that causes
         * look like flaky tests and are not.
         */
        reuseExistingServer: false,
        timeout: 60_000,
        env: {
            APP_ENV: 'testing',
            APP_DEBUG: 'true',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: 'database/e2e.sqlite',
            // The e2e database is seeded fresh by the global setup below.
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            QUEUE_CONNECTION: 'sync',
            BROADCAST_CONNECTION: 'null',
        },
    },

    globalSetup: './tests/e2e/global-setup.ts',
});
