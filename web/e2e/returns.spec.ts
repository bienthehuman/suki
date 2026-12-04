import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { as, shippedOrder } from './api';
import { session } from './roles';

// Recording returns (warehouse) and deciding them (sales manager), on desktop. The order is the
// test's own: a Kanto Central order for soap no other test orders, shipped through the API.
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

async function findOrder(page: Page, number: string) {
  await page.getByLabel('Order number').fill(number);
  await page.getByRole('button', { name: 'Find order' }).click();
}

test.describe('warehouse staff and a sales manager', () => {
  test.use({ storageState: session('warehouse') });

  test('record returns that the manager approves and rejects; only approved goods go back on the shelf', async ({
    page,
    browser,
  }) => {
    const order = await shippedOrder(browser, 'SOAP-101', 3);
    const stock = await as(browser, 'warehouse');
    const onHand = async () =>
      (await stock.api.get(`/stock-levels?product_id=${order.productId}`)).data[0].on_hand as number;
    const before = await onHand();

    await page.goto('/returns');
    await page.getByRole('link', { name: 'Record a return' }).click();
    await findOrder(page, 'SO-2026-999999');
    await expect(page.getByText('No shipped order SO-2026-999999 from your warehouse.')).toBeVisible();

    await findOrder(page, order.number.toLowerCase());
    const form = page.getByRole('heading', { name: order.number });
    await expect(form).toBeVisible();
    await expect(page.getByText(/^3 \w+ shipped$/)).toBeVisible();
    const qty = page.getByLabel(/^Came back of /);
    await qty.fill('2');
    await page.getByLabel('Why it came back').fill('Wrappers torn in the truck');
    expect(await axe(page)).toEqual([]);
    await page.getByRole('button', { name: 'Record return' }).click();

    await expect(page.getByRole('heading', { level: 1 })).toContainText(/RET-\d{4}-\d{6}/);
    const approveNumber = (await page.getByRole('heading', { level: 1 }).innerText()).replace(/^Return\s*/, '').trim();
    await expect(page.getByText('Waiting for a sales manager.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Approve return' })).toHaveCount(0);
    expect(await onHand()).toBe(before);

    // One more can come back; a second return takes it, and then nothing is left.
    await page.goto('/returns/new');
    await findOrder(page, order.number);
    await expect(page.getByText(/2 waiting for approval/)).toBeVisible();
    await page.getByLabel(/^Came back of /).fill('1');
    await page.getByLabel('Why it came back').fill('Customer ordered too many');
    await page.getByRole('button', { name: 'Record return' }).click();
    await expect(page.getByText('Waiting for a sales manager.')).toBeVisible();
    const rejectNumber = (await page.getByRole('heading', { level: 1 }).innerText()).replace(/^Return\s*/, '').trim();
    await page.goto('/returns/new');
    await findOrder(page, order.number);
    await expect(
      page.getByText('Everything on this order has already come back, or is waiting for approval.'),
    ).toBeVisible();

    // The sales manager approves the first and rejects the second.
    const manager = await as(browser, 'sales_manager');
    const m = manager.page;
    await m.goto('/returns?status=pending');
    await m.getByRole('link', { name: approveNumber }).click();
    await expect(m.getByText('Wrappers torn in the truck')).toBeVisible();
    expect(await axe(m)).toEqual([]);
    await m.getByRole('button', { name: 'Approve return' }).click();
    await expect(m.getByText('Back on the shelf.')).toBeVisible();
    await expect(m.getByRole('button', { name: 'Approve return' })).toHaveCount(0);
    expect(await onHand()).toBe(before + 2);

    await m.goto('/returns?status=pending');
    await m.getByRole('link', { name: rejectNumber }).click();
    await m.getByRole('button', { name: 'Reject return' }).click();
    const dialog = m.getByRole('alertdialog', { name: `Reject ${rejectNumber}?` });
    await dialog.getByLabel('Reason').fill('They keep the extra bar');
    await dialog.getByRole('button', { name: `Reject ${rejectNumber}` }).click();
    await expect(dialog).toBeHidden();
    await expect(m.getByText('They keep the extra bar')).toBeVisible();
    expect(await onHand()).toBe(before + 2);
    await manager.close();

    // Rejected units can be recorded again.
    await page.goto('/returns/new');
    await findOrder(page, order.number);
    await expect(page.getByText(/2 back already/)).toBeVisible();
    await expect(page.getByLabel(/^Came back of /)).toBeVisible();
    await stock.close();
  });
});
