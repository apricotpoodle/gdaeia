import { expect, test } from '@playwright/test';

test('un super-administrateur enregistre les réglages de duplication des DAE', async ({ page }) => {
    const email = process.env.E2E_ADMIN_EMAIL;
    const password = process.env.E2E_ADMIN_PASSWORD;
    if (!email || !password) {
        throw new Error('E2E_ADMIN_EMAIL et E2E_ADMIN_PASSWORD doivent être définis.');
    }

    await page.goto('/users/login');
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: /Connexion sécurisée/ }).click();

    await page.goto('/workflow-settings');
    await expect(page.getByRole('heading', { name: 'Paramétrage global du workflow' })).toBeVisible();
    await page.getByRole('tab', { name: 'Paramètres des DAE' }).click();

    const grid = page.locator('#workflow-duplicate-reset-fields-grid');
    const row = grid.locator('.tabulator-row').filter({ hasText: 'Description RH' });
    const valueCell = row.locator('.tabulator-cell').nth(2);
    await expect(valueCell).toHaveText('Oui');

    await valueCell.click();
    await row.getByRole('checkbox', { name: 'Description RH' }).click();
    await expect(valueCell).toHaveText('Non');

    await page.reload();
    await page.getByRole('tab', { name: 'Paramètres des DAE' }).click();
    const reloadedValue = page
        .locator('#workflow-duplicate-reset-fields-grid .tabulator-row')
        .filter({ hasText: 'Description RH' })
        .locator('.tabulator-cell')
        .nth(2);
    await expect(reloadedValue).toHaveText('Non');
});
