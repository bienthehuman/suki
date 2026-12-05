import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { ROLES, session, signIn, type Role } from './roles';

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function axe(page: Page) {
  const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
  return violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`);
}

/** Each role's start page and screens (docs/RBAC.md, docs/DESIGN_SYSTEM.md principle 1). */
const EXPECTED: Record<Role, { start: string; heading: string; nav: string[] }> = {
  customer: { start: '/catalog', heading: 'Catalog', nav: ['Catalog', 'Orders', 'Invoices'] },
  sales_rep: { start: '/orders', heading: 'Orders', nav: ['Catalog', 'Orders', 'Invoices', 'Customers', 'Stock'] },
  sales_manager: {
    start: '/approvals',
    heading: 'Approvals',
    nav: ['Approvals', 'Pick lists', 'Orders', 'Invoices', 'Customers', 'Stock', 'Returns', 'Reports'],
  },
  warehouse: { start: '/pick-lists', heading: 'Pick lists', nav: ['Pick lists', 'Stock', 'Transfers', 'Returns'] },
  admin: {
    start: '/products',
    heading: 'Products',
    nav: [
      'Pick lists',
      'Orders',
      'Invoices',
      'Customers',
      'Stock',
      'Transfers',
      'Reports',
      'Products',
      'Price lists',
      'Warehouses',
      'Users',
      'Audit log',
    ],
  },
};

async function navLabels(page: Page, isMobile: boolean) {
  if (isMobile) await page.getByRole('button', { name: 'Open navigation' }).click();
  const nav = page.getByRole('navigation', { name: 'Main' }).filter({ visible: true });
  const labels = await nav.getByRole('link').allInnerTexts();
  if (isMobile) await page.keyboard.press('Escape');
  return labels.map((l) => l.trim());
}

for (const role of ROLES) {
  test.describe(role, () => {
    test.use({ storageState: session(role) });

    test(`starts on their task, offers only their screens, and passes axe in light and dark`, async ({
      page,
      isMobile,
    }) => {
      const want = EXPECTED[role];
      await page.goto('/');
      await expect(page).toHaveURL(want.start);
      await expect(page.getByRole('heading', { level: 1, name: want.heading })).toBeVisible();
      await expect(page).toHaveTitle(`${want.heading} · Suki`);
      expect(await navLabels(page, isMobile)).toEqual(want.nav);

      for (const scheme of ['light', 'dark'] as const) {
        await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
        expect(await axe(page), scheme).toEqual([]);
      }
    });
  });
}

test.describe('the content security policy', () => {
  test.use({ storageState: session('admin') });

  test('blocks nothing the app needs on any screen', async ({ page, isMobile }) => {
    test.skip(isMobile, 'the policy is the same on every viewport; the desktop run reads the sidebar');
    await page.addInitScript(() => {
      (window as unknown as { violations: string[] }).violations = [];
      document.addEventListener('securitypolicyviolation', (e) =>
        (window as unknown as { violations: string[] }).violations.push(`${e.violatedDirective} ${e.sourceFile}`),
      );
    });
    await page.goto('/');
    const links = page.getByRole('navigation', { name: 'Main' }).getByRole('link');
    await expect(links.first()).toBeVisible(); // evaluateAll doesn't wait: an empty list would check nothing
    const hrefs = await links.evaluateAll((as) => as.map((a) => a.getAttribute('href')));
    expect(hrefs.length).toBeGreaterThan(5);
    for (const href of hrefs) {
      await page.goto(href ?? '/');
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
      // React Aria injects one <style> for touch handling; the CSP allows it by hash. Wait for it:
      // checking before it exists would pass for nothing.
      await expect
        .poll(() =>
          page.evaluate(() => {
            const style = document.getElementById('react-aria-pressable-style') as HTMLStyleElement | null;
            return style === null ? 'absent' : style.sheet === null ? 'blocked' : 'applied';
          }),
        )
        .toBe('applied');
      expect(await page.evaluate(() => (window as unknown as { violations: string[] }).violations)).toEqual([]);
    }
  });
});

test.describe('a customer', () => {
  test.use({ storageState: session('customer') });

  test('is refused a staff screen they type in', async ({ page }) => {
    await page.goto('/products');
    await expect(page.getByText("You don't have access to this.")).toBeVisible();
    await expect(page).toHaveTitle('No access · Suki');
  });

  test('gets the bigger customer controls', async ({ page }) => {
    await page.goto('/catalog');
    await page.getByRole('button', { name: /Account/ }).click();
    const box = await page.getByRole('button', { name: 'Sign out' }).boundingBox();
    expect(box?.height).toBe(40);
  });
});

test.describe('the account panel', () => {
  test.use({ storageState: session('sales_manager') });

  test('shows who is signed in and switches the theme', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await page.goto('/approvals');
    await page.getByRole('button', { name: /Account/ }).click();
    const panel = page.getByRole('dialog', { name: 'Account' });
    await expect(panel).toContainText('Sales manager');
    await panel.getByRole('radio', { name: 'Dark' }).click();
    expect(await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).toBe('rgb(15, 20, 18)');
    expect(await axe(page)).toEqual([]);
  });
});

test.describe('signed out', () => {
  test('a screen sends you to sign in, and back to it afterwards', async ({ page, isMobile }) => {
    test.skip(isMobile, 'one sign-in per run: the API allows 5 a minute per email');
    await page.goto('/orders?status=draft');
    await expect(page).toHaveURL('/login?next=%2Forders%3Fstatus%3Ddraft');
    await expect(page).toHaveTitle('Sign in · Suki');
    expect(await axe(page)).toEqual([]);

    await signIn(page, 'sales_rep2@suki.test');
    await expect(page).toHaveURL('/orders?status=draft');
  });

  test('wrong credentials are answered on the form, and nothing else happens', async ({ page }) => {
    await page.goto('/login');
    await signIn(page, 'nobody@suki.test', 'not-the-password');
    await expect(page.getByText('These credentials do not match an active account.')).toBeVisible();
    await expect(page.getByLabel('Email')).toHaveAttribute('aria-invalid', 'true');
    await expect(page).toHaveURL('/login');
    expect(await axe(page)).toEqual([]);
  });

  test('signing out ends the session', async ({ page, isMobile }) => {
    test.skip(isMobile, 'one sign-in per run: the API allows 5 a minute per email');
    await page.goto('/login');
    await signIn(page, 'sales_rep3@suki.test');
    await expect(page).toHaveURL('/orders');
    await page.getByRole('button', { name: /Account/ }).click();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page).toHaveURL('/login');

    await page.goto('/customers');
    await expect(page).toHaveURL('/login?next=%2Fcustomers');
    expect((await page.request.get('/api/v1/me')).status()).toBe(401);
  });
});

test.describe('on a phone', () => {
  test.use({ storageState: session('warehouse') });

  test('the navigation is a drawer that closes on Escape and after choosing', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'phone only');
    await page.goto('/pick-lists');
    await expect(page.getByRole('navigation', { name: 'Main' })).toBeHidden();

    await page.getByRole('button', { name: 'Open navigation' }).click();
    await expect(page.getByRole('dialog', { name: 'Navigation' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog', { name: 'Navigation' })).toBeHidden();

    await page.getByRole('button', { name: 'Open navigation' }).click();
    await page.getByRole('dialog', { name: 'Navigation' }).getByRole('link', { name: 'Stock' }).click();
    await expect(page).toHaveURL('/stock');
    await expect(page.getByRole('dialog', { name: 'Navigation' })).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  });
});
