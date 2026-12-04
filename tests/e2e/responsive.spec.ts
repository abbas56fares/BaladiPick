import { expect, test } from '@playwright/test';
import { accounts, signIn } from './helpers';

/**
 * The parts of the Phase 11 redesign that only exist at phone width: the
 * navigation drawer, and tables that become stacked rows.
 *
 * This project runs on a Pixel 7 viewport — see playwright.config.ts.
 */
test.describe('on a phone', () => {
    test('the navigation is a drawer that slides in over the content', async ({ page }) => {
        await signIn(page, accounts.shop);

        const drawer = page.locator('[data-drawer]');

        // Closed: translated fully off-screen, not merely hidden.
        await expect(drawer).toHaveAttribute('aria-hidden', 'true');

        await page.getByRole('button', { name: 'Open navigation' }).click();

        await expect(drawer).toHaveAttribute('data-open', 'true');
        await expect(drawer.getByRole('link', { name: 'Dashboard' })).toBeVisible();

        // It is an overlay, not a header that pushed the page down.
        const box = await drawer.boundingBox();
        expect(box!.x).toBeLessThanOrEqual(1);
        expect(box!.height).toBeGreaterThan(300);

        await page.getByRole('button', { name: 'Close navigation' }).click();
        await expect(drawer).toHaveAttribute('data-open', 'false');
    });

    test('the drawer closes on escape and on the overlay', async ({ page }) => {
        await signIn(page, accounts.shop);

        await page.getByRole('button', { name: 'Open navigation' }).click();
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-drawer]')).toHaveAttribute('data-open', 'false');

        await page.getByRole('button', { name: 'Open navigation' }).click();
        await expect(page.locator('[data-drawer]')).toHaveAttribute('data-open', 'true');

        // Tap the scrim to the right of the drawer. A point on the left is
        // underneath the drawer itself, which would swallow the tap.
        const scrim = page.locator('[data-drawer-scrim]');
        const box = (await scrim.boundingBox())!;
        await scrim.click({ position: { x: box.width - 20, y: box.height / 2 } });

        await expect(page.locator('[data-drawer]')).toHaveAttribute('data-open', 'false');
    });

    test('the page never scrolls sideways', async ({ page }) => {
        await signIn(page, accounts.shop);

        for (const url of ['/shop/dashboard', '/shop/orders', '/shop/points']) {
            await page.goto(url);

            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth - document.documentElement.clientWidth
            );

            // A wide table scrolls inside its own container; the body does not.
            expect(overflow, `${url} scrolls sideways`).toBeLessThanOrEqual(1);
        }
    });

    test('the desktop rail is not rendered at this width', async ({ page }) => {
        await signIn(page, accounts.shop);

        await expect(page.getByRole('button', { name: 'Open navigation' })).toBeVisible();
        await expect(page.locator('aside.lg\\:flex')).toBeHidden();
    });
});
