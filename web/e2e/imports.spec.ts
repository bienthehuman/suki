import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { session } from './roles';

// The queued CSV import, on desktop: the worker imports while the page follows along.
// SKUs carry the run's time, so the test can run again on the same database.
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'office work is a desktop task'));
test.use({ storageState: session('admin') });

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

test('an admin imports products from a CSV and downloads the rows it skipped', async ({ page }) => {
  const tag = Date.now().toString(36).toUpperCase();
  const csv = [
    'sku,barcode,name,unit,base_price,reorder_point',
    `E2E-${tag}-1,E2E${tag}1,Imported tea ${tag},box,99.50,5`,
    `E2E-${tag}-2,E2E${tag}2,Imported coffee ${tag},box,free,5`,
    `E2E-${tag}-3,E2E${tag}3,Imported cocoa ${tag},box,120,0`,
  ].join('\n');
  const fileName = `products-${tag}.csv`;

  await page.goto('/products');
  await page.getByRole('link', { name: 'Import from CSV' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Import products' })).toBeVisible();
  expect(await axe(page)).toEqual([]);

  await expect(page.getByRole('button', { name: 'Import', exact: true })).toBeDisabled();
  await page
    .locator('input[type=file]')
    .setInputFiles({ name: fileName, mimeType: 'text/csv', buffer: Buffer.from(csv) });
  await expect(page.getByText(fileName)).toBeVisible();
  await page.getByRole('button', { name: 'Import', exact: true }).click();

  // The worker picks it up; the page polls until it is done.
  const run = page.getByRole('listitem', { name: fileName });
  await expect(run.getByText('Completed')).toBeVisible({ timeout: 30_000 });
  await expect(run).toContainText('2 imported, 1 skipped of 3 rows');
  expect(await axe(page)).toEqual([]);

  const saving = page.waitForEvent('download');
  await run.getByRole('button', { name: 'Download the skipped rows' }).click();
  const report = await saving;
  const text = await readFile((await report.path())!, 'utf8');
  expect(text).toContain(`3,"The base price must be in pesos, like 283.20.",E2E-${tag}-2,`);
  expect(text).not.toContain(`E2E-${tag}-1`);

  await page.goto(`/products?q=E2E-${tag}`);
  await expect(page.getByRole('rowheader', { name: `Imported tea ${tag}` })).toBeVisible();
  await expect(page.getByRole('rowheader', { name: `Imported cocoa ${tag}` })).toBeVisible();
  await expect(page.getByRole('rowheader', { name: `Imported coffee ${tag}` })).toHaveCount(0);
});

test.describe('a sales manager', () => {
  test.use({ storageState: session('sales_manager') });

  test('has no import', async ({ page }) => {
    await page.goto('/products/import');
    await expect(page.getByRole('heading', { level: 1, name: 'Import products' })).toHaveCount(0);
  });
});
