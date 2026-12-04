import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs, submittedOrder } from './api';
import { session } from './roles';

// Adding and changing customers (admin), and assigning a pick list (manager), on desktop.
// The customers are the test's own; the pick list comes from a fresh Kanto Central order
// for a coffee no other test orders, cancelled at the end.
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'office work is a desktop task'));

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function axe(page: Page) {
  const out: string[] = [];
  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
    const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
    out.push(...violations.map((v) => `${scheme} ${v.id}`));
  }
  return out;
}

/** A select's button is named by its value, then its label: "Base prices Price list". */
async function select(page: Page, scope: ReturnType<Page['getByRole']>, label: string, option: string) {
  await scope.getByRole('button', { name: new RegExp(` ${label}$`) }).click();
  await page.getByRole('option', { name: option, exact: true }).click();
}

test.describe('an admin', () => {
  test.use({ storageState: session('admin') });

  test('adds a customer, refusing a bad limit and a taken code, then changes and deactivates it', async ({ page }) => {
    const code = `E2E-${Date.now().toString(36).toUpperCase()}`;
    await page.goto('/customers');
    await page.getByRole('button', { name: 'Add customer' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add a customer' });
    await dialog.getByLabel('Code').fill('DEMO');
    await dialog.getByLabel('Name').fill('Bagong Tindahan');
    await dialog.getByLabel('Credit limit (₱)').fill('12.345');
    await expect(dialog.getByText('Pesos, like 50,000.')).toBeVisible();
    await dialog.getByLabel('Credit limit (₱)').fill('50,000');
    await select(page, dialog, 'Sales rep', 'Demo sales rep');
    await select(page, dialog, 'Price list', 'Wholesale');
    await select(page, dialog, 'Home warehouse', 'South warehouse');
    await dialog.getByRole('button', { name: 'Add customer' }).click();
    await expect(dialog.getByText('Another customer has this code.')).toBeVisible();
    expect(await axe(page)).toEqual([]);

    await dialog.getByLabel('Code').fill(code);
    await dialog.getByRole('button', { name: 'Add customer' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Bagong Tindahan');
    const account = page.getByRole('region', { name: 'Account' });
    await expect(account.getByText('Demo sales rep')).toBeVisible();
    await expect(account.getByText('Wholesale')).toBeVisible();
    await expect(account.getByText('South warehouse')).toBeVisible();
    await expect(page.getByText('₱50,000.00').first()).toBeVisible();

    await page.getByRole('button', { name: 'Change details' }).click();
    const change = page.getByRole('dialog', { name: 'Change Bagong Tindahan' });
    await expect(change.getByLabel('Credit limit (₱)')).toHaveValue('50000.00');
    await change.getByLabel('Credit limit (₱)').fill('20000');
    await select(page, change, 'Price list', 'Base prices');
    await change.getByText('Active', { exact: true }).click();
    await expect(change.getByText("Their buyers are signed out and can't sign in.")).toBeVisible();
    await change.getByRole('button', { name: 'Save changes' }).click();
    await expect(change).toBeHidden();
    await expect(page.getByText('Inactive.', { exact: true })).toBeVisible();
    await expect(account.getByText('Base prices')).toBeVisible();
    await expect(page.getByText('₱20,000.00').first()).toBeVisible();
    expect(await axe(page)).toEqual([]);
  });
});

test.describe('a sales manager', () => {
  test.use({ storageState: session('sales_manager') });

  test("assigns a pick list to one of its warehouse's pickers", async ({ page, browser }) => {
    // The rep places the order; it's within credit, so it's approved and gets a pick list.
    const rep = await browser.newContext({ storageState: session('sales_rep') });
    const repPage = await rep.newPage();
    await repPage.goto('/orders');
    const api = await apiAs(repPage);
    const kanto = (await api.get('/customers?search=Kanto')).data[0].id as number;
    const coffee = (await api.get(`/products?search=COFF-101&customer_id=${kanto}`)).data[0].id as number;
    const order = await submittedOrder(repPage, [{ product_id: coffee, qty: 1 }], kanto);
    await rep.close();
    expect(order.status).toBe('approved');

    await page.goto('/pick-lists');
    const list = (await (await apiAs(page)).get('/pick-lists?status=open&limit=100')).data.find(
      (l: { order_number: string }) => l.order_number === order.number,
    );
    await page.goto(`/pick-lists/${list.id}`);
    await expect(page.getByText('Nobody is picking it yet.')).toBeVisible();

    await page.getByRole('button', { name: 'Assign' }).click();
    const dialog = page.getByRole('dialog', { name: `Assign ${order.number}` });
    await select(page, dialog, 'Picker', 'Demo warehouse');
    expect(await axe(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'Assign' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Demo warehouse has it.')).toBeVisible();

    await page.getByRole('button', { name: 'Reassign' }).click();
    await expect(page.getByText('Whatever they picked stays picked.')).toBeVisible();
    await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click();

    // Clean up: the order is cancelled, which voids its list.
    await (await apiAs(page)).post(`/orders/${order.id}/cancel`, { reason: 'e2e clean-up' });
  });
});
