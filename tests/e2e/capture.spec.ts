import { expect, test } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { accounts, signIn } from './helpers';

/**
 * Capture the screenshots the documentation uses.
 *
 * Tagged `@capture` and excluded from ordinary runs by `grepInvert` in
 * playwright.config.ts — it asserts almost nothing, it produces images. Run it
 * with `npm run screenshots`.
 *
 * It exists because the previous screenshots were deleted along with the
 * Bootstrap interface they showed, and retaking two dozen images by hand is
 * exactly the sort of chore that silently stops happening.
 *
 * The images land *outside* this repository, in the local-only documentation
 * repo next to it, because that is where the documentation lives and none of
 * it is published. A clone without that sibling folder simply creates it.
 */
const OUT = '../project-docs/screenshots';

const desktopShots: Array<[keyof typeof accounts | null, string, string]> = [
    [null, '/', 'landing/home'],
    [null, '/login', 'landing/sign-in'],

    ['admin', '/admin/dashboard', 'admin/overview'],
    ['admin', '/admin/accounts', 'admin/accounts'],
    ['admin', '/admin/accounts/1', 'admin/account-detail'],
    ['admin', '/admin/accounts/1/ledger', 'admin/points-ledger'],
    ['admin', '/admin/drivers', 'admin/drivers'],
    ['admin', '/admin/verification', 'admin/verification-queue'],
    ['admin', '/admin/payouts', 'admin/driver-payouts'],
    ['admin', '/admin/reports', 'admin/reports'],
    ['admin', '/admin/audit', 'admin/audit-log'],
    ['admin', '/admin/settings', 'admin/settings'],

    ['shop', '/shop/dashboard', 'shop/dashboard'],
    ['shop', '/shop/orders/create', 'shop/create-order'],
    ['shop', '/shop/orders', 'shop/orders'],
    ['shop', '/shop/points', 'shop/points'],

    ['driverBike', '/delivery/dashboard', 'delivery/dashboard'],
    ['driverBike', '/delivery/map', 'delivery/available-orders'],
    ['driverBike', '/delivery/earnings', 'delivery/earnings'],
];

const phoneShots: Array<[keyof typeof accounts, string, string]> = [
    ['shop', '/shop/dashboard', 'shop/dashboard-phone'],
    ['shop', '/shop/orders', 'shop/orders-phone'],
    ['driverBike', '/delivery/map', 'delivery/available-orders-phone'],
];

async function capture(page: import('@playwright/test').Page, file: string, fullPage: boolean): Promise<void> {
    const path = `${OUT}/${file}.png`;
    mkdirSync(path.split('/').slice(0, -1).join('/'), { recursive: true });

    // Maps and the polled lists need a moment to paint.
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(1_200);

    await page.screenshot({ path, fullPage });
}

test.describe('@capture desktop', () => {
    test.use({ viewport: { width: 1360, height: 1000 } });

    for (const [as, path, file] of desktopShots) {
        test(`capture ${file}`, async ({ page }) => {
            if (as) {
                await signIn(page, accounts[as]);
            }

            await page.goto(path);
            await expect(page.locator('body')).toBeVisible();
            await capture(page, file, true);
        });
    }
});

test.describe('@capture phone', () => {
    // A phone viewport rather than a full device descriptor: spreading a device
    // here would change the browser type, which Playwright will not allow
    // inside a describe block.
    test.use({ viewport: { width: 412, height: 915 }, hasTouch: true, isMobile: true });

    for (const [as, path, file] of phoneShots) {
        test(`capture ${file}`, async ({ page }) => {
            await signIn(page, accounts[as]);
            await page.goto(path);
            await expect(page.locator('body')).toBeVisible();
            await capture(page, file, false);
        });
    }
});
