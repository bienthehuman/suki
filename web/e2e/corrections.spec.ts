import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs } from './api';
import { session } from './roles';

// An admin's corrections and transfer planning, on desktop. Stock changes use butter
// biscuits, which no other test touches; transfers are planned from SOUTH, which the MAIN
// picker in the stock tests can't ship.
test.describe.configure({ mode: 'serial' });
test.use({ storageState: session('admin') });
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'admin work is a desktop task'));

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

async function mainOnHand(page: Page, productId: number) {
  const levels = (await (await apiAs(page)).get(`/stock-levels?product_id=${productId}`)).data as {
    warehouse_id: number;
    on_hand: number;
  }[];
  const main = (await (await apiAs(page)).get('/warehouses')).data.find((w: { code: string }) => w.code === 'MAIN').id;
  return levels.find((l) => l.warehouse_id === main)?.on_hand ?? -1;
}

test("opens a product's ledger, adjusts it, and reverses the adjustment", async ({ page }) => {
  await page.goto('/stock?q=BISC-101');
  await page.getByRole('grid', { name: 'Stock levels' }).getByRole('link').first().click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText('butter biscuits');
  const productId = Number(page.url().split('/').pop());
  const found = `Found behind pallet ${Date.now()}`; // unique, so a retry can't match the last attempt's row
  const before = await mainOnHand(page, productId);
  const movements = page.getByRole('grid', { name: 'Movements' });
  await expect(movements.getByText('Received').first()).toBeVisible(); // the seeded opening stock

  await page.getByRole('button', { name: 'Adjust stock' }).click();
  const dialog = page.getByRole('dialog', { name: 'Adjust stock' });
  await dialog.getByLabel('Change').fill('0');
  await expect(dialog.getByText('A whole number other than 0, like -2.')).toBeVisible();
  await dialog.getByLabel('Change').fill('+3');
  await dialog.getByLabel('Reason').fill(found);
  expect(await axe(page)).toEqual([]);
  await dialog.getByRole('button', { name: 'Post adjustment' }).click();
  await expect(dialog).toBeHidden();
  expect(await mainOnHand(page, productId)).toBe(before + 3);

  // The newest row is the adjustment; load everything, then reverse it.
  while (await page.getByRole('button', { name: 'Load more' }).isVisible())
    await page.getByRole('button', { name: 'Load more' }).click();
  const adjusted = movements.getByRole('row').filter({ hasText: found });
  await expect(adjusted.getByText('+3')).toBeVisible();
  await adjusted.getByRole('button', { name: /^Reverse the adjusted/ }).click();
  const confirm = page.getByRole('alertdialog', { name: 'Reverse this movement?' });
  await expect(confirm.getByText('Posts the opposite (−3) as an adjustment.')).toBeVisible();
  await confirm.getByLabel('Reason').fill(`Counted twice ${found.slice(-13)}`);
  await confirm.getByRole('button', { name: 'Reverse it' }).click();
  await expect(confirm).toBeHidden();
  await expect(adjusted.getByText('Reversed')).toBeVisible();
  await expect(adjusted.getByRole('button', { name: /^Reverse/ })).toBeHidden(); // once only
  await expect(
    movements
      .getByRole('row')
      .filter({ hasText: `Counted twice ${found.slice(-13)}` })
      .getByText('-3'),
  ).toBeVisible();
  expect(await mainOnHand(page, productId)).toBe(before);
});

test('plans a transfer, refuses one to the same warehouse, and cancels it with a reason', async ({ page }) => {
  await page.goto('/transfers');
  await page.getByRole('button', { name: 'Plan transfer' }).click();
  const dialog = page.getByRole('dialog', { name: 'Plan a transfer' });
  const pick = async (label: string, option: string) => {
    // A select's button is named by its label and its value, so find it through the label.
    await dialog.getByText(label, { exact: true }).locator('xpath=..').getByRole('button').click();
    await page.getByRole('option', { name: option }).click();
  };
  await pick('From', 'South warehouse');
  await pick('To', 'South warehouse');
  await dialog.getByLabel('Add a product').fill('BISC-101');
  await dialog.getByRole('button', { name: 'Add line' }).click();
  await expect(dialog.getByRole('list', { name: 'Lines to send' }).getByRole('listitem')).toHaveCount(1);
  await dialog.getByRole('button', { name: 'Plan transfer' }).click();
  await expect(dialog.getByText('Choose a different warehouse to send to.')).toBeVisible();
  expect(await axe(page)).toEqual([]);

  await pick('To', 'Main warehouse');
  await dialog.getByRole('button', { name: 'Plan transfer' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText('TR-');
  await expect(page.getByText('Open', { exact: true }).first()).toBeVisible();
  await expect(page.getByRole('button', { name: /^Ship TR-/ })).toBeHidden(); // admins plan; the source ships

  await page.getByRole('button', { name: 'Cancel transfer' }).click();
  await page.getByRole('alertdialog').getByLabel('Reason').fill('Planned by mistake');
  await page
    .getByRole('alertdialog')
    .getByRole('button', { name: /^Cancel TR-/ })
    .click();
  await expect(page.getByText('Cancelled', { exact: true }).first()).toBeVisible();
  await expect(page.getByText('Planned by mistake')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Cancel transfer' })).toBeHidden();
});
