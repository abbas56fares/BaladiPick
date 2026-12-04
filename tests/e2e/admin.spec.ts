import { expect, test } from '@playwright/test';
import { accounts, signIn, statValue } from './helpers';

/**
 * The operator's screens, which Phase 10 rebuilt around accounts and money.
 */
test.describe('the operator', () => {
    test('the overview leads with what needs a decision', async ({ page }) => {
        await signIn(page, accounts.admin);

        await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible();

        // Money first, and "revenue" no longer appears anywhere, because the
        // old figure was a sum of fees nobody had been paid.
        await expect(page.getByText('Points sold')).toBeVisible();
        await expect(page.getByText('Points used')).toBeVisible();
        await expect(page.getByText(/revenue/i)).toHaveCount(0);

        await expect(page.getByText('Running out of points')).toBeVisible();
        await expect(page.getByText('Waiting to be verified')).toBeVisible();
        await expect(page.getByText('Needs a human')).toBeVisible();
    });

    test('accounts are sorted by who is closest to running out', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.getByRole('link', { name: 'Shops' }).first().click();

        await expect(page.getByRole('heading', { name: 'Shop accounts' })).toBeVisible();

        const balances = await page.locator('tbody tr td:nth-child(2)').allTextContents();
        const numbers = balances.map((value) => Number(value.trim()));

        expect(numbers.length).toBeGreaterThan(1);
        expect([...numbers].sort((a, b) => a - b)).toEqual(numbers);
    });

    test('a top-up asks for the password again and lands in the ledger', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.goto('/admin/accounts');
        await page.getByRole('link', { name: 'Open' }).first().click();

        const before = await statValue(page, 'points-left');

        await page.getByRole('button', { name: 'Top up' }).first().click();

        const dialog = page.locator('#top-up');
        await expect(dialog).toBeVisible();

        await dialog.getByLabel('Points to add', { exact: true }).fill('40');
        await dialog.getByLabel('Payment reference', { exact: true }).fill('E2E-TOPUP-1');
        await dialog.getByLabel('Your password', { exact: true }).fill(accounts.admin.password);
        await dialog.getByRole('button', { name: 'Add the points' }).click();

        await expect(page.getByText(/40 points added/)).toBeVisible();

        const after = await statValue(page, 'points-left');
        expect(after).toBe(before + 40);

        // Every credit is explained by a row, with the payment reference on it.
        await page.getByRole('link', { name: 'Full ledger' }).first().click();
        await expect(page.getByText('E2E-TOPUP-1').first()).toBeVisible();
    });

    test('a top-up with the wrong password changes nothing', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.goto('/admin/accounts');
        await page.getByRole('link', { name: 'Open' }).first().click();

        const before = await statValue(page, 'points-left');

        await page.getByRole('button', { name: 'Top up' }).first().click();

        const dialog = page.locator('#top-up');
        await dialog.getByLabel('Points to add', { exact: true }).fill('999');
        await dialog.getByLabel('Payment reference', { exact: true }).fill('E2E-SHOULD-FAIL');
        await dialog.getByLabel('Your password', { exact: true }).fill('definitely-wrong');
        await dialog.getByRole('button', { name: 'Add the points' }).click();

        await expect(page.getByText(/password is required to confirm this/)).toBeVisible();

        const after = await statValue(page, 'points-left');
        expect(after).toBe(before);
    });

    test('drivers are one list with a vehicle filter', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.goto('/admin/drivers');

        await expect(page.getByRole('heading', { name: 'Drivers' })).toBeVisible();

        await page.locator('select[name="vehicle"]').selectOption('bike');
        await page.getByRole('button', { name: 'Filter' }).click();

        const vehicles = await page.locator('tbody tr td:nth-child(2)').allTextContents();
        expect(vehicles.length).toBeGreaterThan(0);
        vehicles.forEach((value) => expect(value.trim().toLowerCase()).toContain('bike'));

        // The three separate bike/car/pickup screens are gone.
        await page.goto('/admin/deliveries-bikes');
        await expect(page.locator('body')).toContainText(/404|not found/i);
    });

    test('orders are searched, not browsed', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.getByRole('link', { name: 'Find an order' }).first().click();

        // No results until something is searched for: the empty state explains
        // what to type instead of listing every order that ever existed.
        await expect(page.getByText('Search for an order')).toBeVisible();

        await page.getByPlaceholder(/Order number/).fill('1');
        await page.getByRole('button', { name: 'Search' }).click();

        await expect(page.getByRole('cell', { name: '#1' })).toBeVisible();
    });

    test('every operator action is in the audit log', async ({ page }) => {
        await signIn(page, accounts.admin);
        await page.goto('/admin/audit');

        await expect(page.getByRole('heading', { name: 'Audit log' })).toBeVisible();
        // The top-up test above runs first and writes one.
        await expect(page.getByText(/Points · top up/).first()).toBeVisible();
    });
});
