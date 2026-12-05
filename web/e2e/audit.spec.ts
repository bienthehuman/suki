import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs, as, shippedOrder } from './api';
import { session } from './roles';

// An order's history (manager, buyer) and the raw audit log (admin), on desktop. The order is
// the test's own: a Kanto Central order for noodles no other test orders, shipped through the API.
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

/** A select's button is named by its value, then its label: "Every kind Record". */
async function select(page: Page, label: string, option: string) {
  await page.getByRole('button', { name: new RegExp(` ${label}$`) }).click();
  await page.getByRole('option', { name: option, exact: true }).click();
}

test.describe('a sales manager and an admin', () => {
  test.use({ storageState: session('sales_manager') });

  test("read an order's history, then its raw rows in the audit log", async ({ page, browser }) => {
    const order = await shippedOrder(browser, 'NOOD-101', 2);

    await page.goto(`/orders/${order.id}`);
    const history = page.getByRole('list', { name: 'What happened' });
    await expect(history.getByRole('listitem')).toHaveCount(6); // created, submitted, claimed, picking, packed, shipped
    await expect(history.getByRole('listitem').first()).toContainText('Demo sales rep started the order');
    await expect(history.getByText('Demo sales rep submitted it, within credit')).toBeVisible();
    await expect(history.getByText('Demo warehouse took the pick list')).toBeVisible();
    await expect(history.getByRole('listitem').last()).toContainText('Demo warehouse shipped it');
    expect(await axe(page)).toEqual([]);

    // Invoicing adds to the story.
    await page.getByRole('button', { name: 'Invoice order' }).click();
    await page.goto(`/orders/${order.id}`);
    await expect(history.getByText(/Demo sales manager invoiced it as INV-\d{4}-\d{6}/)).toBeVisible();

    // The admin finds the same order's raw rows, with what the submit recorded about credit.
    const admin = await as(browser, 'admin');
    const a = admin.page;
    await a.goto('/audit-log');
    await select(a, 'Record', 'Orders');
    await a.getByLabel('Record id').fill(String(order.id));
    const log = a.getByRole('list', { name: 'Audit log' });
    await expect(log.getByRole('listitem')).toHaveCount(6); // created, submitted, picking, packed, shipped, invoiced
    const submitted = log.getByRole('listitem').filter({ hasText: 'order.submitted' });
    await submitted.getByText('What changed').click();
    await expect(submitted.getByText(/"credit_limit"/)).toBeVisible();
    expect(await axe(a)).toEqual([]);

    await a.getByLabel('Action').fill('order');
    await expect(a.getByText('Like order.cancelled, or order. for all of them.')).toBeVisible();
    await a.getByLabel('Action').fill('order.shipped');
    await expect(log.getByRole('listitem')).toHaveCount(1);
    await expect(log.getByRole('listitem')).toContainText('Demo warehouse order.shipped');
    await admin.close();
  });
});

test.describe('a buyer', () => {
  test.use({ storageState: session('customer') });

  test("sees their order's history with staff by role, and nothing about picking", async ({ page }) => {
    await page.goto('/orders');
    const shipped = (await (await apiAs(page)).get('/orders?status=invoiced&limit=1')).data[0] as { id: number };
    await page.goto(`/orders/${shipped.id}`);

    const history = page.getByRole('list', { name: 'What happened' });
    await expect(history.getByText('The warehouse shipped it')).toBeVisible();
    await expect(history.getByText(/A sales manager invoiced it as INV-/)).toBeVisible();
    await expect(history.getByText(/pick list/)).toHaveCount(0);
    await expect(history.getByText(/Demo (warehouse|sales manager)/)).toHaveCount(0);
    expect(await axe(page)).toEqual([]);
  });
});
