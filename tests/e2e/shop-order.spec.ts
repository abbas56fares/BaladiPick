import { expect, test } from '@playwright/test';
import { accounts, pinNearShop, signIn, statValue } from './helpers';

/**
 * A shop creating an order — the flow everything else depends on.
 */
test.describe('a shop creates an order', () => {
    test('the first orders of the day are free and the allowance counts down', async ({ page }) => {
        await signIn(page, accounts.shop);

        /*
         * Both ways of paying for an order are on the dashboard, because
         * running out of each has a different consequence: no free orders left
         * means waiting until midnight, no points means topping up.
         */
        await expect(page.locator('[data-stat="free-orders-left-today"]')).toBeVisible();
        await expect(page.locator('[data-stat="points-left"]')).toBeVisible();

        const freeBefore = await statValue(page, 'free-orders-left-today');
        const pointsBefore = await statValue(page, 'points-left');

        expect(freeBefore).toBeGreaterThan(0);

        await page.getByRole('link', { name: 'New order' }).first().click();
        await expect(page.getByRole('heading', { name: 'New order' })).toBeVisible();

        await page.getByLabel('Client name', { exact: true }).fill('Playwright Client');
        await page.getByLabel('Client phone', { exact: true }).fill('71234567');
        await page.getByLabel('Contents', { exact: true }).fill('One box of coffee');
        await page.getByLabel('Value of the goods', { exact: true }).fill('25');
        await page.getByLabel('Vehicle needed', { exact: true }).selectOption('bike');

        // The map picker writes the coordinates into hidden fields; clicking the
        // map is what a person does, so that is what the test does.
        await pinNearShop(page);

        await page.getByRole('button', { name: 'Create the order' }).click();

        // A free order, and the message says so — along with the cash fee the
        // client owes the driver, which never touches the points.
        await expect(page.getByText(/Order created with a free order/)).toBeVisible();
        await expect(page.getByText(/client pays the driver/)).toBeVisible();

        await page.goto('/shop/dashboard');

        expect(await statValue(page, 'free-orders-left-today')).toBe(freeBefore - 1);
        expect(await statValue(page, 'points-left')).toBe(pointsBefore);
    });

    test('an order beyond the vehicle range is refused with a reason', async ({ page }) => {
        await signIn(page, accounts.shop);
        await page.goto('/shop/orders/create');

        await page.getByLabel('Client name', { exact: true }).fill('Too Far Away');
        await page.getByLabel('Client phone', { exact: true }).fill('71234567');
        await page.getByLabel('Contents', { exact: true }).fill('Coffee');
        await page.getByLabel('Value of the goods', { exact: true }).fill('10');
        await page.getByLabel('Vehicle needed', { exact: true }).selectOption('bike');

        // Tripoli, far outside a bike's range, typed through the search box.
        await page.locator('#client-location-search').fill('Tripoli, Lebanon');
        await page.locator('#client-location-search-btn').click();
        await page.locator('#client-location-results button').first().click();

        await page.getByRole('button', { name: 'Create the order' }).click();

        await expect(page.getByText(/exceeds maximum range/)).toBeVisible();
    });
});
