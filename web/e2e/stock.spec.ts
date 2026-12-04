import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs } from './api';
import { session } from './roles';

// The warehouse user is MAIN's. Stock changes here use drinking water and bathroom tissue,
// which no other test orders, so counts elsewhere stay put. Transfers are the seeded ones.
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

async function onHand(page: Page, sku: string) {
  const levels = (await (await apiAs(page)).get(`/stock-levels?search=${sku}`)).data as {
    sku: string;
    on_hand: number;
  }[];
  return levels.find((l) => l.sku === sku)?.on_hand ?? -1;
}

async function add(page: Page, code: string) {
  await page.getByLabel('Barcode or SKU').fill(code);
  await page.getByLabel('Barcode or SKU').press('Enter');
}

test.describe('warehouse staff', () => {
  test.use({ storageState: session('warehouse') });

  test('see their stock, search it, and filter to what is running low', async ({ page }) => {
    await page.goto('/stock');
    await expect(page.getByRole('heading', { level: 1, name: 'Stock' })).toBeVisible();
    await expect(page.getByRole('columnheader', { name: 'Warehouse' })).toBeHidden(); // their own only
    await page.getByRole('searchbox', { name: 'Search' }).fill('WATR');
    await expect(page.getByText('WATR-101').filter({ visible: true })).toBeVisible();
    await page.getByText('Below the reorder point only').click();
    await expect(page).toHaveURL(/low=1/);
    expect(await axe(page)).toEqual([]);
  });

  test('receive goods by scanning, and on hand goes up', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'receiving is done standing up, on a phone');
    await page.goto('/stock/receive');
    const before = await onHand(page, 'WATR-101');

    await add(page, 'NOPE-999');
    await expect(page.getByText('No single product matches NOPE-999.')).toBeVisible();
    await add(page, 'WATR-101');
    await expect(page.getByRole('list', { name: 'Lines' }).getByRole('listitem')).toHaveCount(1);
    await add(page, 'WATR-101');
    await expect(page.getByText('is already on the list')).toBeVisible();
    await expect(page.getByLabel('Barcode or SKU')).toBeFocused();

    const qty = page.getByRole('textbox', { name: /^Received of/ });
    await qty.fill('5');
    await qty.press('Tab');
    expect(await axe(page)).toEqual([]);
    await page.getByRole('button', { name: 'Receive (1 line)' }).click();
    await expect(page.getByText('Received 1 line. On hand has gone up.')).toBeVisible();
    expect(await onHand(page, 'WATR-101')).toBe(before + 5);
  });

  test('count a shelf: a match posts nothing, a difference posts one', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'counting is done standing up, on a phone');
    await page.goto('/stock/count');
    const before = await onHand(page, 'TISS-101');

    await add(page, 'TISS-101');
    await expect(page.getByText(`On record: ${before}`)).toBeVisible();
    await page.getByRole('button', { name: 'Post the count (1 line)' }).click();
    await expect(page.getByText('Everything matched what was on record. Nothing posted.')).toBeVisible();
    expect(await onHand(page, 'TISS-101')).toBe(before);

    await add(page, 'TISS-101');
    const qty = page.getByRole('textbox', { name: /^Counted of/ });
    await qty.fill(String(before + 2));
    await qty.press('Tab');
    await page.getByRole('button', { name: 'Post the count (1 line)' }).click();
    await expect(page.getByText('Posted 1 difference.')).toBeVisible();
    expect(await onHand(page, 'TISS-101')).toBe(before + 2);
  });

  test('ship the transfer leaving their warehouse, and receive the one arriving, short with a reason', async ({
    page,
    isMobile,
  }) => {
    test.skip(!isMobile, 'the warehouse works the seeded transfers once per run');
    await page.goto('/transfers?status=open');
    // One leaving MAIN: an admin test may be planning others, from SOUTH, at the same time.
    await page
      .getByRole('list', { name: 'Transfers' })
      .getByRole('listitem')
      .filter({ hasText: /Main warehouse\s*South warehouse/ })
      .first()
      .getByRole('link')
      .click();
    const ship = page.getByRole('button', { name: /^Ship TR-/ });
    await expect(ship).toBeVisible();
    expect(await axe(page)).toEqual([]);
    await ship.click();
    await expect(page.getByText('In transit', { exact: true }).first()).toBeVisible();
    await expect(ship).toBeHidden(); // MAIN sent it; SOUTH receives it

    await page.goto('/transfers?status=in_transit');
    // The one arriving at MAIN, shipped by the south warehouse in the seed.
    // Two are in transit now: the one MAIN just sent, and the one coming from SOUTH.
    const links = page.getByRole('list', { name: 'Transfers' }).getByRole('listitem');
    await links
      .filter({ hasText: /South warehouse\s*Main warehouse/ })
      .first()
      .getByRole('link')
      .click();
    const receive = page.getByRole('button', { name: /^Receive TR-/ });
    await expect(receive).toBeVisible();

    const first = page.getByRole('textbox', { name: /^Arrived of/ }).first();
    const sent = Number(await first.inputValue());
    await first.fill(String(sent - 1));
    await first.press('Tab');
    await expect(receive).toBeDisabled(); // a shortfall needs a reason
    await page.getByLabel(/^Why 1 didn't arrive/).fill('Box crushed in the truck');
    expect(await axe(page)).toEqual([]);
    await receive.click();
    await expect(page.getByText(/was received\.$/)).toBeVisible();
    await expect(page.getByText('1: Box crushed in the truck').filter({ visible: true })).toBeVisible();
  });
});

test.describe('an admin', () => {
  test.use({ storageState: session('admin') });

  test('sees every warehouse and every transfer, but ships and receives none', async ({ page, isMobile }) => {
    test.skip(isMobile, 'a desktop task');
    await page.goto('/stock');
    await expect(page.getByRole('columnheader', { name: 'Warehouse' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Receive' })).toBeHidden();

    await page.goto('/transfers');
    const rows = page.getByRole('grid', { name: 'Transfers' }).getByRole('row');
    await expect(rows.nth(1)).toBeVisible();
    await rows.nth(1).getByRole('link').click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('TR-');
    await expect(page.getByRole('button', { name: /^(Ship|Receive) TR-/ })).toHaveCount(0);
    expect(await axe(page)).toEqual([]);
  });
});
