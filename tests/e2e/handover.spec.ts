import { expect, test } from '@playwright/test';
import { accounts, codeFrom, pinNearShop, signIn } from './helpers';

/**
 * The two-factor handover, end to end in a browser: a driver accepts, the shop
 * confirms the pickup against the driver's code, and the client's code closes
 * the delivery.
 *
 * This is the flow that cannot be shortcut — neither side can move the order on
 * its own — so it is worth driving through the real screens.
 */
test('an order goes from available to delivered through both confirmations', async ({ page }) => {
    // --- the shop posts the job ---
    await signIn(page, accounts.shop);
    await page.goto('/shop/orders/create');

    await page.getByLabel('Client name', { exact: true }).fill('Handover Client');
    await page.getByLabel('Client phone', { exact: true }).fill('71000111');
    await page.getByLabel('Contents', { exact: true }).fill('Two coffees');
    await page.getByLabel('Value of the goods', { exact: true }).fill('12');
    await page.getByLabel('Vehicle needed', { exact: true }).selectOption('bike');
    await pinNearShop(page);
    await page.getByRole('button', { name: 'Create the order' }).click();

    // Matches both flashes: a free order out of the day's allowance, and one
    // paid for with a point. Which it is depends on how many orders this run
    // has already placed, and the handover is the same either way.
    await expect(page.getByText(/Order created/)).toBeVisible();

    const orderNumber = await page.locator('td').filter({ hasText: /^#\d+$/ }).first().textContent();
    const orderId = orderNumber!.replace('#', '').trim();

    await page.getByRole('button', { name: 'Sign out' }).first().click();

    // --- a driver takes it ---
    await signIn(page, accounts.driverBike);
    await page.goto('/delivery/map');

    // Accept this order specifically. The list also holds the seeded orders,
    // and taking the first one would walk the rest of the test through a
    // different order than the one it created.
    const row = page.locator('#available-list > div').filter({ hasText: new RegExp(`#${orderId}\\b`) });
    await expect(row).toBeVisible({ timeout: 15_000 });
    await row.getByRole('button', { name: 'Accept' }).click();

    await expect(page.getByText('Show this at the shop')).toBeVisible();

    // The QR payload is printed under the code so it can be typed if a camera
    // will not read it — which is also how a test reads it.
    const qrPayload = (await page.locator('code').first().textContent())!.trim();
    expect(qrPayload).toContain('ORDER-');

    await page.getByRole('button', { name: 'Sign out' }).first().click();

    // --- the shop hands the goods over ---
    await signIn(page, accounts.shop);
    await page.goto(`/shop/orders/${orderId}`);

    await expect(page.getByText('Confirm the pickup')).toBeVisible();
    await page.getByLabel("Driver's code", { exact: true }).fill(qrPayload);
    await page.getByRole('button', { name: 'Confirm' }).click();

    const confirmation = await page.getByText(/Pickup confirmed/).textContent();
    const deliveryCode = codeFrom(confirmation!);

    await page.getByRole('button', { name: 'Sign out' }).first().click();

    // --- the driver closes it with the client's code ---
    await signIn(page, accounts.driverBike);
    await page.goto(`/delivery/orders/${orderId}`);

    await expect(page.getByText('Close the delivery')).toBeVisible();
    await page.getByLabel("The client's code", { exact: true }).fill(deliveryCode);
    await page.getByRole('button', { name: 'Mark delivered' }).click();

    await expect(page.getByText(/Order delivered/)).toBeVisible();

    await page.goto(`/delivery/orders/${orderId}`);
    await expect(page.getByText('Delivered').first()).toBeVisible();
});

/*
 * A wrong code is covered in full by OrderLifecycleTest — wrong code, expired
 * code, a code on an order that was never picked up. A browser test for it
 * would depend on an order happening to be in transit, and a test that skips
 * itself protects nothing.
 */
