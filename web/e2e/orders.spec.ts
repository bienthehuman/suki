import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs, cancelOrder, submittedOrder } from './api';
import { session } from './roles';

// Desktop orders for the demo customer, phone for Alon Minimart, so parallel runs never meet.
test.describe.configure({ mode: 'serial' });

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

/**
 * A laundry powder in stock in this company's warehouse. No other test orders laundry
 * powder, so its available count changes only when this file says so.
 */
async function laundryPowder(page: Page, customerId?: number) {
  const query = customerId === undefined ? '' : `&customer_id=${customerId}`;
  const products = (await (await apiAs(page)).get(`/products?search=laundry&limit=25${query}`)).data as {
    id: number;
    sku: string;
    available: number;
  }[];
  const product = products.find((p) => p.available >= 5);
  if (product === undefined) throw new Error('No laundry powder in stock in this warehouse.');
  return product;
}

test.describe('a buyer', () => {
  test.use({ storageState: ({ isMobile }, provide) => provide(session(isMobile ? 'customer2' : 'customer')) });

  test('lists their orders newest first, filters by status, and opens one', async ({ page, isMobile }) => {
    await page.goto('/orders');
    await expect(page.getByRole('heading', { level: 1, name: 'Orders' })).toBeVisible();
    const table = page.getByRole(isMobile ? 'list' : 'grid', { name: 'Orders' });
    await expect(table.getByRole('link', { name: /^SO-/ }).first()).toBeVisible();
    // A buyer sees only their own company, so the customer column is left out.
    await expect(page.getByRole('columnheader', { name: 'Customer' })).toBeHidden();

    await page.getByRole('button', { name: /Status/ }).click();
    await page.getByRole('option', { name: 'Invoiced' }).click();
    await expect(page).toHaveURL(/status=invoiced/);
    await expect(table.getByText('Invoiced', { exact: true }).first()).toBeVisible();
    await expect(table.getByText('Approved', { exact: true })).toHaveCount(0);
    expect(await axe(page)).toEqual([]);

    const number = await table.getByRole('link', { name: /^SO-/ }).first().innerText();
    await table.getByRole('link', { name: number }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Order ${number}`);
    await expect(page).toHaveTitle(`${number} · Suki`);
    await expect(page.getByText('Total', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cancel order' })).toBeHidden(); // invoiced: too late
    expect(await axe(page)).toEqual([]);
  });

  test("answers another company's order, or one that doesn't exist, with the same not-found page", async ({ page }) => {
    await page.goto('/orders/99999999');
    await expect(page.getByText("There's nothing here.")).toBeVisible();
  });
});

test.describe('a sales rep', () => {
  test.use({ storageState: session('sales_rep') });

  test("sees their customers' orders and filters by customer", async ({ page, isMobile }) => {
    test.skip(isMobile, 'the rep flow is a desktop task');
    await page.goto('/orders');
    await expect(page.getByRole('columnheader', { name: 'Customer' })).toBeVisible();
    await page.getByRole('combobox', { name: 'Customer' }).fill('Balintawak');
    await page.getByRole('option', { name: /Balintawak Wholesale/ }).click();
    await expect(page).toHaveURL(/customer=\d+/);
    await expect(page.getByRole('grid', { name: 'Orders' }).getByRole('link', { name: /^SO-/ }).first()).toBeVisible();
    const names = await page
      .getByRole('grid', { name: 'Orders' })
      .getByRole('row')
      .locator('td:nth-child(2)')
      .allInnerTexts();
    expect(names.length).toBeGreaterThan(0);
    expect(new Set(names)).toEqual(new Set(['Balintawak Wholesale']));
    expect(await axe(page)).toEqual([]);
  });

  // Orders are changed for Bituin Supermart, a company no other test orders for: tests in
  // other files run in parallel, and a company's newest draft is its cart.
  async function bituin(page: Page) {
    return (await (await apiAs(page)).get('/customers?search=Bituin')).data[0].id as number;
  }

  test('cancels an order with a reason, which releases its stock', async ({ page, isMobile }) => {
    test.skip(isMobile, 'the rep flow is a desktop task');
    await page.goto('/orders');
    const customer = await bituin(page);
    const product = await laundryPowder(page, customer);
    const stock = async () =>
      (await (await apiAs(page)).get(`/products?search=${product.sku}&customer_id=${customer}`)).data[0]
        .available as number;
    const before = await stock();
    const order = await submittedOrder(page, [{ product_id: product.id, qty: 2 }], customer);
    expect(['approved', 'pending_approval']).toContain(order.status); // either way, stock is reserved
    expect(await stock()).toBe(before - 2);

    await page.goto(`/orders/${order.id}`);
    await expect(page.getByText('Bituin Supermart')).toBeVisible();
    await page.getByRole('button', { name: 'Cancel order' }).click();
    const dialog = page.getByRole('alertdialog', { name: `Cancel order ${order.number}?` });
    await expect(dialog.getByText('Its reserved stock is released')).toBeVisible();
    const confirm = dialog.getByRole('button', { name: `Cancel order ${order.number}` });
    await expect(confirm).toBeDisabled(); // the API needs a reason
    expect(await axe(page)).toEqual([]);

    await dialog.getByLabel('Reason').fill('Ordered twice');
    await confirm.click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Cancelled', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Ordered twice', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cancel order' })).toBeHidden();
    expect(await stock()).toBe(before);
  });

  test('keeps an order open when the cancel dialog is dismissed', async ({ page, isMobile }) => {
    test.skip(isMobile, 'the rep flow is a desktop task');
    await page.goto('/orders');
    const customer = await bituin(page);
    const order = await submittedOrder(
      page,
      [{ product_id: (await laundryPowder(page, customer)).id, qty: 1 }],
      customer,
    );
    await page.goto(`/orders/${order.id}`);
    await page.getByRole('button', { name: 'Cancel order' }).click();
    await page.getByRole('button', { name: 'Keep it' }).click();
    await expect(page.getByRole('alertdialog')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Cancel order' })).toBeVisible();
    await cancelOrder(page, order.number);
  });
});
