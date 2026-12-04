import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { apiAs } from './api';
import { session } from './roles';

// Pickers work on phones, so the picking flow runs in the phone project, and the manager's
// view in the desktop one: the two never reach for the same list.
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

type Line = { id: number; barcode: string; name: string; qty_to_pick: number; qty_picked: number };

async function scan(page: Page, barcode: string, qty: number) {
  await page.getByLabel('Barcode').fill(barcode);
  const howMany = page.getByRole('textbox', { name: 'How many' });
  await howMany.fill(String(qty));
  await howMany.press('Tab'); // the number commits on blur
  await page.getByLabel('Barcode').press('Enter');
}

test.describe('a picker', () => {
  test.use({ storageState: session('warehouse') });

  test('claims a list, picks it by scanning, corrects a line, then packs and ships', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'pickers work on phones; the desktop run checks the manager view');
    await page.goto('/pick-lists?tab=unclaimed');
    const card = page.getByRole('list', { name: 'To claim' }).getByRole('listitem').first();
    const number = await card.getByRole('link').innerText();
    await card.getByRole('button', { name: `Claim ${number}` }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Pick list for ${number}`);
    await expect(page.getByText('Assigned to you.')).toBeVisible();
    await expect(page.getByLabel('Barcode')).toBeFocused();
    expect(await axe(page)).toEqual([]);

    const id = Number(page.url().split('/').pop());
    const lines = (await (await apiAs(page)).get(`/pick-lists/${id}`)).data.lines as Line[];

    await scan(page, '0000000000000', 1);
    await expect(page.getByText("0000000000000 isn't on this list.")).toBeVisible();

    for (const line of lines) {
      await scan(page, line.barcode, line.qty_to_pick - line.qty_picked);
      await expect(page.getByText(`of ${line.name}.`)).toBeVisible();
    }
    await expect(page.getByLabel('Barcode')).toBeHidden(); // nothing left to scan
    await expect(page.getByText('Done')).toHaveCount(lines.length);

    const first = lines[0]!;
    await page.getByRole('button', { name: `Unpick ${first.name}` }).click();
    await expect(page.getByRole('button', { name: `Pack ${number}` })).toBeHidden();
    await scan(page, first.barcode, first.qty_to_pick);

    await page.getByRole('button', { name: `Pack ${number}` }).click();
    await expect(page.getByRole('button', { name: `Ship ${number}` })).toBeVisible();
    await page.getByRole('button', { name: 'Unpack' }).click();
    await page.getByRole('button', { name: `Pack ${number}` }).click();
    await page.getByRole('button', { name: `Ship ${number}` }).click();
    await expect(page.getByText(`${number} has shipped.`)).toBeVisible();
    expect(await axe(page)).toEqual([]);
  });
});

test.describe('a sales manager', () => {
  test.use({ storageState: session('sales_manager') });

  test('sees the lists being picked, but picks nothing', async ({ page, isMobile }) => {
    test.skip(isMobile, 'a desktop task');
    await page.goto('/pick-lists');
    await expect(page.getByRole('tab', { name: 'Open' })).toBeVisible();
    // The tabs show the app's focus ring to keyboard users.
    await page.getByRole('tab', { name: 'Open' }).focus();
    await page.keyboard.press('ArrowRight');
    const picked = page.getByRole('tab', { name: 'Picked' });
    await expect(picked).toBeFocused();
    expect(await picked.evaluate((el) => getComputedStyle(el).outlineStyle)).not.toBe('none');
    await page.keyboard.press('ArrowLeft');
    await expect(page.getByRole('tab', { name: 'Mine' })).toBeHidden();
    const card = page.getByRole('list', { name: 'Open' }).getByRole('listitem').first();
    await expect(card).toBeVisible();
    await expect(card.getByRole('button', { name: /^Claim/ })).toBeHidden();
    expect(await axe(page)).toEqual([]);

    await card.getByRole('link').click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('SO-');
    await expect(page.getByLabel('Barcode')).toBeHidden();
    await expect(page.getByRole('button', { name: /^(Claim|Pack|Ship)/ })).toHaveCount(0);
  });
});
