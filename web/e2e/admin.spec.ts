import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { session } from './roles';

// The admin's catalog screens, on desktop. e2e's database is rebuilt before every run, and
// the names here carry the run's time, so a retry never trips over its own first attempt.
test.describe.configure({ mode: 'serial' });
test.use({ storageState: session('admin') });

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const run = Date.now().toString(36).toUpperCase();

async function axe(page: Page) {
  const out: string[] = [];
  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
    const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
    out.push(...violations.map((v) => `${scheme} ${v.id}`));
  }
  return out;
}

test.beforeEach(({ isMobile }) => test.skip(isMobile, 'admin work is a desktop task'));

test('adds a product, refuses bad input, changes it and takes it off sale', async ({ page }) => {
  const sku = `E2E-${run}`;
  await page.goto('/products');
  await page.getByRole('button', { name: 'Add product' }).click();
  const dialog = page.getByRole('dialog', { name: 'Add a product' });
  await dialog.getByLabel('SKU').fill(sku);
  await dialog.getByLabel('Barcode').fill(`B${run}`);
  await dialog.getByLabel('Name').fill('Test calamansi concentrate, 1 L');
  await dialog.getByLabel('Unit', { exact: true }).fill('case');
  await dialog.getByLabel('Base price (₱)').fill('abc');
  await expect(dialog.getByText('Pesos, like 313.88.')).toBeVisible();
  expect(await axe(page)).toEqual([]);

  await dialog.getByLabel('Base price (₱)').fill('1,250.50');
  await dialog.getByRole('button', { name: 'Add product' }).click();
  await expect(dialog).toBeHidden();

  await page.getByRole('searchbox', { name: 'Search' }).fill(sku);
  const row = page.getByRole('row').filter({ hasText: sku });
  await expect(row.getByText('₱1,250.50')).toBeVisible();

  await row.getByRole('button', { name: /^Change / }).click();
  const change = page.getByRole('dialog', { name: /^Change Test calamansi/ });
  await expect(change.getByLabel('Base price (₱)')).toHaveValue('1250.50');
  await change.getByLabel('Base price (₱)').fill('1300');
  await change.getByText('For sale').click();
  await change.getByRole('button', { name: 'Save changes' }).click();
  await expect(change).toBeHidden();
  await expect(row.getByText('₱1,300.00')).toBeVisible();
  await expect(row.getByText('Not for sale')).toBeVisible();

  // A second product with the same SKU is the API's 422, shown on its field.
  await page.getByRole('button', { name: 'Add product' }).click();
  const again = page.getByRole('dialog', { name: 'Add a product' });
  await again.getByLabel('SKU').fill(sku);
  await again.getByLabel('Barcode').fill(`C${run}`);
  await again.getByLabel('Name').fill('Duplicate');
  await again.getByLabel('Unit', { exact: true }).fill('case');
  await again.getByLabel('Base price (₱)').fill('1');
  await again.getByRole('button', { name: 'Add product' }).click();
  await expect(again.getByText('Another product has this SKU or barcode.')).toBeVisible();
  await again.getByRole('button', { name: 'Cancel' }).click();
});

test('builds a price list: tiers added, repriced and removed, then the list deactivated', async ({ page }) => {
  const name = `E2E list ${run}`;
  await page.goto('/price-lists');
  await page.getByRole('button', { name: 'Add price list' }).click();
  await page.getByRole('dialog').getByLabel('Name').fill(name);
  await page.getByRole('dialog').getByRole('button', { name: 'Add price list' }).click();
  await page.getByRole('link', { name }).click();
  await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
  await expect(page.getByText('No tiers yet.').filter({ visible: true })).toBeVisible();

  await page.getByRole('button', { name: 'Add tier' }).click();
  const tier = page.getByRole('dialog', { name: 'Add a tier' });
  await tier.getByLabel('Product').fill('NOPE-404');
  await tier.getByLabel('From quantity').fill('10');
  await tier.getByLabel('Unit price (₱)').fill('300');
  await tier.getByRole('button', { name: 'Add tier' }).click();
  await expect(tier.getByText('No single product matches NOPE-404.')).toBeVisible();
  await tier.getByLabel('Product').fill('RICE-101');
  await tier.getByRole('button', { name: 'Add tier' }).click();
  await expect(tier).toBeHidden();

  const row = page.getByRole('row').filter({ hasText: 'RICE-101' });
  await expect(row.getByText('₱300.00')).toBeVisible();
  expect(await axe(page)).toEqual([]);

  await row.getByRole('button', { name: /^Change the price/ }).click();
  await page.getByRole('dialog').getByLabel('Unit price (₱)').fill('289.75');
  await page.getByRole('dialog').getByRole('button', { name: 'Save price' }).click();
  await expect(row.getByText('₱289.75')).toBeVisible();

  await row.getByRole('button', { name: /^Remove the tier/ }).click();
  await expect(page.getByRole('alertdialog').getByText('Submitted orders keep their prices.')).toBeVisible();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Remove tier' }).click();
  await expect(page.getByText('No tiers yet.').filter({ visible: true })).toBeVisible();

  await page.getByRole('button', { name: 'Rename or deactivate' }).click();
  await page.getByRole('dialog').getByText('Active').click();
  await page.getByRole('dialog').getByRole('button', { name: 'Save changes' }).click();
  await expect(page.getByText('This list is inactive.')).toBeVisible();
});

test('adds a warehouse and takes it out of service', async ({ page }) => {
  const code = `E2E-${run}`;
  await page.goto('/warehouses');
  await page.getByRole('button', { name: 'Add warehouse' }).click();
  await page.getByRole('dialog').getByLabel('Code').fill(code);
  await page.getByRole('dialog').getByLabel('Name').fill('Test north warehouse');
  await page.getByRole('dialog').getByRole('button', { name: 'Add warehouse' }).click();
  const row = page.getByRole('row').filter({ hasText: code });
  await expect(row).toBeVisible();

  await row.getByRole('button', { name: 'Change Test north warehouse' }).click();
  await page.getByRole('dialog').getByText('Taking orders').click();
  await page.getByRole('dialog').getByRole('button', { name: 'Save changes' }).click();
  await expect(row.getByText('Not taking orders')).toBeVisible();
  expect(await axe(page)).toEqual([]);
});
