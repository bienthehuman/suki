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

test.describe('a sales rep', () => {
  test.use({ storageState: session('sales_rep') });

  test('has no reports', async ({ page }) => {
    await page.goto('/reports/sales');
    await expect(page.getByRole('heading', { level: 1, name: 'Sales by customer' })).toHaveCount(0);
  });
});
