import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { apiAs, cancelOrder, submittedOrder } from './api';
import { session } from './roles';

// Orders are placed for Ilaw Convenience, which the demo seed puts on hold, so they wait
// for a manager. Holds are tried on Sampaguita Mart. No other test touches either company.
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

/** A rep places an order for Ilaw Convenience; it waits because the account is on hold. */
async function pendingOrder(browser: Browser) {
  const context = await browser.newContext({
    storageState: session('sales_rep'),
    baseURL: test.info().project.use.baseURL,
  });
  const page = await context.newPage();
  await page.goto('/orders');
  const api = await apiAs(page);
  const customer = (await api.get('/customers?search=Ilaw')).data[0].id as number;
  const product = (await api.get(`/products?search=dishwashing&customer_id=${customer}`)).data.find(
    (p: { available: number }) => p.available > 0,
  );
  const order = await submittedOrder(page, [{ product_id: product.id, qty: 1 }], customer);
  return { order, rep: page, close: () => context.close() };
}

test.describe('a sales manager', () => {
  test.use({ storageState: session('sales_manager') });

  test('sees why an order waits, and approves it after reading the credit', async ({ page, browser, isMobile }) => {
    test.skip(isMobile, 'approvals are a desktop task');
    const { order, rep, close } = await pendingOrder(browser);
    expect(order.status).toBe('pending_approval');
    await rep.goto(`/orders/${order.id}`); // the rep who placed it can't decide it
    await expect(rep.getByText('Waiting for a sales manager.')).toBeVisible();
    await expect(rep.getByRole('button', { name: 'Approve' })).toBeHidden();
    await expect(rep.getByRole('region', { name: 'Customer credit now' })).toBeHidden();

    await page.goto('/approvals');
    const row = page
      .getByRole('grid', { name: 'Orders waiting for approval' })
      .getByRole('row')
      .filter({ hasText: order.number });
    await expect(row.getByText('Ilaw Convenience')).toBeVisible();
    await expect(row.getByText('On hold')).toBeVisible();
    expect(await axe(page)).toEqual([]);

    await row.getByRole('link', { name: order.number }).click();
    const credit = page.getByRole('region', { name: 'Customer credit now' });
    await expect(credit.getByText('Credit limit')).toBeVisible();
    await expect(credit.getByText('On hold')).toBeVisible();
    expect(await axe(page)).toEqual([]);

    await page.getByRole('button', { name: 'Approve' }).click();
    await expect(page.getByText('Approved', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Approve' })).toBeHidden();
    await expect(credit).toBeHidden();

    await page.goto('/approvals');
    await expect(page.getByRole('link', { name: order.number })).toBeHidden(); // gone from the queue
    await cancelOrder(rep, order.number); // releases its stock
    await close();
  });

  test('rejects an order with a reason the buyer sees', async ({ page, browser, isMobile }) => {
    test.skip(isMobile, 'approvals are a desktop task');
    const { order, rep, close } = await pendingOrder(browser);

    await page.goto(`/orders/${order.id}`);
    await page.getByRole('button', { name: 'Reject' }).click();
    const dialog = page.getByRole('alertdialog', { name: `Reject order ${order.number}?` });
    await expect(dialog.getByRole('button', { name: `Reject order ${order.number}` })).toBeDisabled();
    await dialog.getByLabel('Reason').fill('Pay the overdue invoices first');
    await dialog.getByRole('button', { name: `Reject order ${order.number}` }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Rejected', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Pay the overdue invoices first', { exact: true })).toBeVisible();

    await rep.goto(`/orders/${order.id}`); // the rep sees the same reason
    await expect(rep.getByText('Pay the overdue invoices first', { exact: true })).toBeVisible();
    await close();
  });

  test('puts a customer on hold with a reason, and releases them', async ({ page, isMobile }) => {
    test.skip(isMobile, 'holds are a desktop task');
    await page.goto('/customers');
    await page.getByRole('searchbox', { name: 'Search' }).fill('Sampaguita');
    await page.getByRole('link', { name: 'Sampaguita Mart' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Sampaguita Mart' })).toBeVisible();
    await expect(page.getByText('Credit limit')).toBeVisible();
    if (await page.getByRole('button', { name: 'Release hold' }).isVisible()) {
      // A previous run stopped half way: start from released.
      await page.getByRole('button', { name: 'Release hold' }).click();
      await page.getByLabel('Reason').fill('e2e reset');
      await page.getByRole('alertdialog').getByRole('button', { name: 'Release hold' }).click();
    }

    await page.getByRole('button', { name: 'Put on hold' }).click();
    const dialog = page.getByRole('alertdialog', { name: 'Put Sampaguita Mart on hold?' });
    expect(await axe(page)).toEqual([]);
    await dialog.getByLabel('Reason').fill('Cheque bounced');
    await dialog.getByRole('button', { name: 'Put on hold' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Cheque bounced').first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Release hold' })).toBeVisible();

    await page.goto('/customers?on_hold=1');
    await expect(page.getByRole('link', { name: 'Sampaguita Mart' })).toBeVisible();
    await page.getByRole('link', { name: 'Sampaguita Mart' }).click();
    await page.getByRole('button', { name: 'Release hold' }).click();
    await page.getByLabel('Reason').fill('Paid in cash');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Release hold' }).click();
    await expect(page.getByRole('button', { name: 'Put on hold' })).toBeVisible();
    await expect(page.getByText('On hold', { exact: true })).toBeHidden();
  });
});

test.describe('a sales rep', () => {
  test.use({ storageState: session('sales_rep') });

  test('sees only their own customers, and can put none of them on hold', async ({ page, isMobile }) => {
    test.skip(isMobile, 'a desktop task');
    await page.goto('/customers');
    const table = page.getByRole('grid', { name: 'Customers' });
    await expect(table.getByRole('link').first()).toBeVisible();
    const mine = (await (await apiAs(page)).get('/customers?limit=100')).data.length;
    await expect(table.getByRole('row')).toHaveCount(Math.min(mine, 25) + 1);

    await table.getByRole('link').first().click();
    await expect(page.getByText('Credit limit')).toBeVisible();
    await expect(page.getByRole('button', { name: /hold/i })).toBeHidden();
    expect(await axe(page)).toEqual([]);
  });
});
