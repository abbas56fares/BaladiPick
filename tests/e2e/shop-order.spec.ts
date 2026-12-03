import { expect, test } from '@playwright/test';
import { accounts, pinNearShop, signIn, statValue } from './helpers';

/**
 * A shop creating an order — the flow everything else depends on.
 */
test.describe('a shop creates an order', () => {
    test('the balance is shown and the order form charges points', async ({ page }) => {
        await signIn(page, accounts.shop);

        // The balance is on the dashboard, because running out stops the shop
        // trading and that has to be impossible to miss.
        await expect(page.locator('[data-stat="points-left"]')).toBeVisible();

        const before = await statValue(page, 'points-left');
        expect(before).toBeGreaterThan(0);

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

        await expect(page.getByText(/Order created\./)).toBeVisible();
        await expect(page.getByText(/points? used/)).toBeVisible();

        await page.goto('/shop/points');
        const after = await statValue(page, 'points-left');

        expect(after).toBeLessThan(before);

        // The charge is explained by a ledger row, not merely deducted.
        await expect(page.getByText('Order', { exact: true }).first()).toBeVisible();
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
