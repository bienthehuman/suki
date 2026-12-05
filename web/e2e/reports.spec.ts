import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs } from './api';
import { session } from './roles';

// The reports, on desktop, against the seeded history (invoices across several months).
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'office work is a desktop task'));
test.use({ storageState: session('sales_manager') });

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

test('a sales manager reads sales by customer and month, and narrows the months', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Reports' }).click();
  await page.getByRole('link', { name: 'Sales by customer' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Sales by customer' })).toBeVisible();

  const table = page.getByRole('grid', { name: 'Sales by customer and month' });
  const all = table.getByRole('row').filter({ has: page.getByRole('rowheader', { name: 'All customers' }) });
  await expect(all).toBeVisible();
  const api = await apiAs(page);
  const report = await api.get('/reports/sales-by-customer');
  expect(report.meta.months).toHaveLength(12);
  await expect(table.getByRole('columnheader')).toHaveCount(14); // customer, 12 months, total
  await expect(all.getByRole('gridcell').last()).toHaveText(report.meta.total.formatted);
  expect(await axe(page)).toEqual([]);

  // The last three months: the table follows, and the URL keeps the choice.
  const months = report.meta.months as string[];
  const label = (m: string) =>
    new Intl.DateTimeFormat('en-PH', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(
      new Date(`${m}-01T00:00:00Z`),
    );
  await page.getByRole('button', { name: / From$/ }).click();
  await page.getByRole('option', { name: label(months[9]!), exact: true }).click();
  await expect(page).toHaveURL(new RegExp(`from=${months[9]}&to=${months[11]}`));
  await expect(table.getByRole('columnheader')).toHaveCount(5);
  const narrowed = await api.get(`/reports/sales-by-customer?from=${months[9]}&to=${months[11]}`);
  await expect(all.getByRole('gridcell').last()).toHaveText(narrowed.meta.total.formatted);

  // Backwards is refused, and says why.
  await page.getByRole('button', { name: / To$/ }).click();
  await page.getByRole('option', { name: label(months[8]!), exact: true }).click();
  await expect(page.getByText('The last month must not be before the first.')).toBeVisible();
});

test('a sales manager reads who owes what, by how late', async ({ page }) => {
  await page.goto('/reports/ar-aging');
  await expect(page.getByRole('heading', { level: 1, name: 'Receivables aging' })).toBeVisible();
  const table = page.getByRole('grid', { name: 'Receivables by days past due' });
  const all = table.getByRole('row').filter({ has: page.getByRole('rowheader', { name: 'All customers' }) });

  const report = await (await apiAs(page)).get('/reports/ar-aging');
  await expect(all.getByRole('gridcell').last()).toHaveText(report.meta.totals.total.formatted);
  await expect(table.getByRole('rowheader').first()).toHaveText(report.data[0].customer_name);
  expect(await axe(page)).toEqual([]);
});

test('a sales manager sees what is low, in every warehouse or one', async ({ page }) => {
  await page.goto('/reports');
  await page.getByRole('link', { name: 'Low stock' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Low stock' })).toBeVisible();
  const table = page.getByRole('grid', { name: 'Low stock' });

  const api = await apiAs(page);
  const every = await api.get('/reports/low-stock');
  expect(every.data.length).toBeGreaterThan(0); // the demo seed has stock below its reorder point
  await expect(table.getByRole('rowheader')).toHaveCount(every.data.length);
  await expect(table.getByRole('rowheader').first()).toHaveText(every.data[0].name);

  // One warehouse: the rows and the URL follow.
  const first = every.data[0];
  await page.getByRole('button', { name: / Warehouse$/ }).click();
  await page.getByRole('option', { name: first.warehouse_name, exact: true }).click();
  await expect(page).toHaveURL(new RegExp(`warehouse=${first.warehouse_id}`));
  const one = await api.get(`/reports/low-stock?warehouse_id=${first.warehouse_id}`);
  await expect(table.getByRole('rowheader')).toHaveCount(one.data.length);
  expect(await axe(page)).toEqual([]); // on one warehouse: axe on every row is slow, and the rows are alike
});

test('a sales manager sees the orders waiting longest for approval', async ({ page }) => {
  await page.goto('/reports/stale-pending?hours=12');
  await expect(page.getByRole('heading', { level: 1, name: 'Waiting for approval' })).toBeVisible();
  const table = page.getByRole('grid', { name: 'Orders waiting for approval' });

  const report = await (await apiAs(page)).get('/reports/stale-pending?hours=12');
  expect(report.meta.hours).toBe(12);
  if (report.data.length === 0) {
    await expect(page.getByText('Nothing has waited that long.')).toBeVisible();
  } else {
    await expect(table.getByRole('rowheader')).toHaveCount(report.data.length);
    await expect(table.getByRole('rowheader').first()).toHaveText(report.data[0].number);
  }
  expect(await axe(page)).toEqual([]);

  // A longer wait keeps its choice in the URL.
  await page.getByRole('button', { name: / Waiting$/ }).click();
  await page.getByRole('option', { name: 'A week or more', exact: true }).click();
  await expect(page).toHaveURL(/hours=168/);
});

test.describe('a sales rep', () => {
  test.use({ storageState: session('sales_rep') });

  test('has no reports', async ({ page }) => {
    for (const [path, title] of [
      ['/reports/sales', 'Sales by customer'],
      ['/reports/low-stock', 'Low stock'],
      ['/reports/stale-pending', 'Waiting for approval'],
    ] as const) {
      await page.goto(path);
      await expect(page.getByRole('heading', { level: 1, name: title })).toHaveCount(0);
    }
  });
});
