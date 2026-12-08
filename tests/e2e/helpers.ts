import { expect, type Page } from '@playwright/test';

/**
 * The accounts `E2ESeeder` creates. Everything shares one password.
 *
 * The default `DatabaseSeeder` does not create these — see tests/e2e/global-setup.ts.
 */
export const accounts = {
    admin: { email: 'admin@baladipick.com', password: 'password123' },
    shop: { email: 'beirut.cafe@baladipick.com', password: 'password123' },
    driverBike: { email: 'ahmed.bike@baladipick.com', password: 'password123' },
} as const;

export async function signIn(page: Page, account: { email: string; password: string }): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email', { exact: true }).fill(account.email);
    await page.getByLabel('Password', { exact: true }).fill(account.password);
    await page.getByRole('button', { name: 'Sign in' }).click();

    // Every role lands on its own dashboard. The navigation itself is not
    // asserted here: on a phone it lives in a closed drawer and is correctly
    // hidden until someone opens it.
    await page.waitForURL(/\/(shop|delivery|admin)\/dashboard/);
}

/**
 * Read a number off one of the statistic tiles.
 *
 * The tiles carry `data-stat="<slug of the label>"` so a test can ask for a
 * figure by name instead of matching a block of text.
 */
export async function statValue(page: Page, slug: string): Promise<number> {
    const text = await page.locator(`[data-stat="${slug}"] [data-stat-value]`).first().textContent();
    const digits = text?.replace(/[^0-9.-]/g, '') ?? '';

    expect(digits, `No number in the "${slug}" tile`).not.toBe('');

    return Number(digits);
}

export async function signOut(page: Page): Promise<void> {
    const signOutButton = page.getByRole('button', { name: 'Sign out' }).first();

    if (await signOutButton.isVisible()) {
        await signOutButton.click();
    } else {
        await page.goto('/login');
    }
}

/**
 * Pin a client a short way from the shop.
 *
 * Clicking a guessed pixel position lands wherever the map happens to be
 * zoomed, which for a bike can be outside its 10 km range and fail the order
 * for the wrong reason. This measures the map and clicks a small, known offset
 * from its centre — the shop's own pin — so the distance is always a couple of
 * kilometres.
 */
export async function pinNearShop(page: Page, mapId = 'client-location'): Promise<void> {
    const map = page.locator(`#${mapId}-map`);
    await expect(map).toBeVisible();

    // Leaflet comes from a CDN, so on a cold run the div exists before the
    // library has attached its click handler. Waiting for a rendered tile is
    // the signal that the map is live — without it the first click is silently
    // swallowed and the failure looks like a bug in the picker.
    await expect(map.locator('img.leaflet-tile').first()).toBeVisible();

    const box = await map.boundingBox();

    if (!box) {
        throw new Error(`The map #${mapId}-map has no layout box.`);
    }

    await map.click({ position: { x: box.width / 2 + 70, y: box.height / 2 } });

    await expect(page.locator(`#${mapId}-lat`)).not.toHaveValue('');
    await expect(page.locator(`#${mapId}-lng`)).not.toHaveValue('');
}

/** The six-digit delivery code out of a flash message. */
export function codeFrom(text: string): string {
    const match = text.match(/\b(\d{6})\b/);

    if (!match) {
        throw new Error(`No six-digit code in: ${text}`);
    }

    return match[1];
}
