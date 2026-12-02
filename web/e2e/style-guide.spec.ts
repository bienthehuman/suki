import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function axe(page: Page) {
  const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
  return violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`);
}

for (const scheme of ['light', 'dark'] as const) {
  test(`style guide passes axe (WCAG 2.2 AA) in ${scheme}`, async ({ page }) => {
    await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
    await page.goto('/style-guide');
    await expect(page.getByRole('heading', { name: 'Style guide' })).toBeVisible();
    await expect(page.getByText('Pass', { exact: true }).filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByText('Fail', { exact: true })).toHaveCount(0);

    expect(await axe(page)).toEqual([]);
  });
}

test('the theme switch overrides the OS and survives a reload', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'light' });
  await page.goto('/style-guide');
  const canvas = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);

  expect(await canvas()).toBe('rgb(245, 247, 246)');
  await page.getByRole('radio', { name: 'Dark' }).click();
  expect(await canvas()).toBe('rgb(15, 20, 18)');
  await page.reload();
  expect(await canvas()).toBe('rgb(15, 20, 18)');
  expect(await axe(page)).toEqual([]);
});

test('every control can be reached by keyboard and shows the focus ring', async ({ page, isMobile }) => {
  test.skip(isMobile, 'keyboard pass on desktop');
  await page.goto('/style-guide');
  await page.getByRole('heading', { name: 'Style guide' }).waitFor();
  let reached = 0;

  for (let i = 0; i < 200; i++) {
    await page.keyboard.press('Tab');
    const focused = await page.evaluate(() => {
      const el = document.activeElement as HTMLElement | null;
      if (el === null || el === document.body) return 'none';
      if (el.dataset.tabbed === 'yes') return 'again'; // came back round: no trap
      el.dataset.tabbed = 'yes';
      const style = getComputedStyle(el);
      const ring = style.outlineStyle !== 'none' && style.outlineWidth !== '0px';
      return ring ? 'ring' : `no ring: ${el.outerHTML.slice(0, 120)}`;
    });
    if (focused === 'none' || focused === 'again') break;
    expect(focused).toBe('ring');
    reached++;
  }

  expect(reached).toBeGreaterThan(20);
});

test('fits a phone without sideways scrolling', async ({ page, isMobile }) => {
  test.skip(!isMobile, 'phone only');
  await page.goto('/style-guide');
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

test('answers an unknown address with the not-found page', async ({ page }) => {
  await page.goto('/no/such/page');
  await expect(page.getByText("There's nothing here.")).toBeVisible();
  await expect(page).toHaveTitle('Not found · Suki');
});
