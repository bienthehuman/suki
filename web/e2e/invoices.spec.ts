import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs, as, shippedOrder } from './api';
import { session } from './roles';

// Invoicing a shipped order, its PDF, payment and voiding, on desktop. The order is the
// test's own: a Kanto Central order for biscuits no other test orders, shipped through the API.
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

test('a manager invoices a shipped order and opens its PDF; an admin unmarks it and voids it', async ({ browser }) => {
  const order = await shippedOrder(browser, 'BISC-502', 2);

  const manager = await as(browser, 'sales_manager');
  const page = manager.page;
  await page.goto(`/orders/${order.id}`);
  await page.getByRole('button', { name: 'Invoice order' }).click();
  await expect(page).toHaveURL(/\/invoices\/\d+$/);
  const number = (await page.getByRole('heading', { level: 1 }).innerText()).replace(/^Invoice\s*/, '').trim();
  expect(number).toMatch(/^INV-\d{4}-\d{6}$/);
  await expect(page.getByText('Kanto Central')).toBeVisible();
  await expect(page.getByRole('link', { name: order.number })).toBeVisible();
  expect(await axe(page)).toEqual([]);

  // The PDF opens in a new tab from a signed link: no session needed, so check what it serves.
  const pdf = page.context().waitForEvent('response', (r) => r.url().includes('/pdf/file?'));
  await page.getByRole('button', { name: 'Open PDF' }).click();
  const response = await pdf;
  expect(response.status()).toBe(200);
  expect(response.headers()['content-type']).toBe('application/pdf');
  expect(response.headers()['content-disposition']).toBe(`inline; filename="${number}.pdf"`);

  await page.getByRole('button', { name: 'Mark paid' }).click();
  await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Mark paid' })).toBeHidden();
  // Managers may mark paid but not undo it.
  await expect(page.getByRole('button', { name: 'Mark unpaid' })).toBeHidden();

  // The order links to its invoice.
  await page.goto(`/orders/${order.id}`);
  await page.getByRole('link', { name: `Invoice ${number}` }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(number);
  await manager.close();

  const admin = await as(browser, 'admin');
  await admin.page.goto(page.url().replace(/^.*(\/invoices\/\d+)$/, '$1'));
  await admin.page.getByRole('button', { name: 'Mark unpaid' }).click();
  const unpaid = admin.page.getByRole('alertdialog', { name: `Mark ${number} unpaid?` });
  await unpaid.getByRole('button', { name: 'Mark unpaid' }).click();
  await expect(unpaid).toBeHidden();

  await admin.page.getByRole('button', { name: 'Void invoice' }).click();
  const voiding = admin.page.getByRole('alertdialog', { name: `Void ${number}?` });
  await voiding.getByLabel('Reason').fill('Billed to the wrong branch');
  expect(await axe(admin.page)).toEqual([]);
  await voiding.getByRole('button', { name: `Void ${number}` }).click();
  await expect(voiding).toBeHidden();
  await expect(admin.page.getByText('Billed to the wrong branch')).toBeVisible();
  await expect(admin.page.getByRole('button', { name: 'Void invoice' })).toBeHidden();

  // Voided, the order can be invoiced again.
  await admin.page.getByRole('link', { name: order.number }).click();
  await expect(admin.page.getByRole('button', { name: 'Invoice order' })).toBeVisible();
  await admin.close();
});

test.describe('a buyer', () => {
  test.use({ storageState: session('customer') });

  test("sees only their company's invoices, without staff actions", async ({ page, browser }) => {
    const manager = await as(browser, 'sales_manager');
    const other = (await manager.api.get('/invoices?limit=50')).data.find(
      (i: { customer_name: string }) => i.customer_name !== 'Demo Customer',
    );
    await manager.close();

    await page.goto('/invoices');
    await expect(page.getByRole('heading', { level: 1, name: 'Invoices' })).toBeVisible();
    await expect(page.getByRole('columnheader', { name: 'Customer' })).toHaveCount(0);
    expect(await axe(page)).toEqual([]);

    const mine = (await (await apiAs(page)).get('/invoices?limit=50')).data as { id: number; number: string }[];
    expect(mine.map((i) => i.number)).not.toContain(other.number);
    // The demo seed gives Demo Customer invoices of its own.
    const first = mine[0];
    expect(first).toBeDefined();
    await page.getByRole('link', { name: first!.number }).click();
    await expect(page.getByRole('button', { name: 'Open PDF' })).toBeVisible();
    await expect(page.getByRole('button', { name: /Mark|Void/ })).toHaveCount(0);

    await page.goto(`/invoices/${other.id}`);
    await expect(page).toHaveTitle(/Not found/);
  });
});
