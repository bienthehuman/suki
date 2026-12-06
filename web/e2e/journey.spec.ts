import { randomUUID } from 'node:crypto';
import AxeBuilder from '@axe-core/playwright';
import { devices, expect, test, type Browser, type Page } from '@playwright/test';
import { apiAs, as } from './api';
import { signIn } from './roles';

/*
 * Acceptance test 12 (docs/BUILD_PLAN.md), and one run through every role: a buyer browses,
 * orders and submits; a sales manager approves; a picker picks, packs and ships; the manager
 * invoices; and the buyer sees each status in turn. All through the screens.
 *
 * The admin sets up a company of its own for each run, with no credit, ordering from the
 * south warehouse, and a buyer for it. So its order always waits for a manager, no other test
 * shares its cart, and the south picker (warehouse2, which no other test uses) owns its list.
 */
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'one run is enough; the picker uses a phone inside it'));
test.setTimeout(120_000);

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

/** A context signed in through the sign-in screen, for accounts e2e/auth.setup.ts doesn't keep. */
async function signedIn(browser: Browser, email: string, password: string, phone = false) {
  const context = await browser.newContext({
    ...(phone ? devices['Pixel 7'] : {}),
    baseURL: test.info().project.use.baseURL,
  });
  const page = await context.newPage();
  await page.goto('/');
  await signIn(page, email, password);
  await expect(page.getByRole('button', { name: /^Account: / })).toBeVisible(); // signed in, on a phone too
  return { page, close: () => context.close() };
}

async function status(page: Page, id: number, label: string) {
  await page.goto(`/orders/${id}`);
  await expect(page.getByText(label, { exact: true }).first()).toBeVisible();
}

test('an order goes from a new buyer through approval, picking, shipping and invoicing', async ({ browser }) => {
  // The admin: a company with no credit, ordering from the south warehouse, and its buyer.
  const admin = await as(browser, 'admin');
  const run = randomUUID().slice(0, 8);
  const south = (await admin.api.get('/warehouses')).data.find((w: { code: string }) => w.code === 'SOUTH').id;
  const company = (
    await (
      await admin.api.post('/customers', {
        code: `JOURNEY-${run}`,
        name: `Journey Store ${run}`,
        credit_limit: 0,
        payment_terms_days: 30,
        warehouse_id: south,
      })
    ).json()
  ).data;
  const email = `journey-${run}@suki.test`;
  const password = `journey-${randomUUID()}`;
  const created = await admin.api.post('/users', {
    name: 'Journey buyer',
    email,
    role: 'customer',
    customer_id: company.id,
    password,
  });
  expect(created.ok()).toBe(true);
  const product = (await admin.api.get(`/products?customer_id=${company.id}&search=SOAP&limit=50`)).data.find(
    (p: { available: number }) => p.available >= 5,
  ) as { sku: string };
  await admin.close();

  // The buyer: browse, add, change the quantity, submit, and see it waiting.
  const buyer = await signedIn(browser, email, password);
  const page = buyer.page;
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Catalog' }).click();
  await page.getByRole('searchbox', { name: 'Search' }).fill(product.sku);
  const rows = page
    .getByRole('grid', { name: 'Products' })
    .getByRole('row')
    .filter({ has: page.getByRole('rowheader') });
  await expect(rows.filter({ hasNotText: product.sku })).toHaveCount(0);
  await rows.first().getByRole('button', { name: /^Add / }).click();
  const cart = page.getByRole('complementary', { name: 'Your order' });
  await expect(cart.getByRole('list', { name: 'Order lines' }).getByRole('listitem')).toHaveCount(1);
  await cart
    .getByRole('group')
    .first()
    .getByRole('button', { name: /Increase/i })
    .click();
  await expect(cart.getByRole('textbox').first()).toHaveValue('2');
  await cart.getByRole('button', { name: 'Submit order' }).click();
  const submitted = cart.getByText(/^Order SO-\d{4}-\d{6} submitted\.$/);
  await expect(submitted).toBeVisible();
  const number = ((await submitted.innerText()).match(/SO-\d{4}-\d{6}/) ?? [''])[0];

  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Orders' }).click();
  await page.getByRole('grid', { name: 'Orders' }).getByRole('link', { name: number }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Order ${number}`);
  await expect(page.getByText('Pending approval', { exact: true }).first()).toBeVisible();
  const id = Number(page.url().split('/').pop());
  expect(await axe(page)).toEqual([]);

  // The sales manager: finds it in the queue and approves it.
  const manager = await as(browser, 'sales_manager');
  await manager.page.goto('/approvals');
  await manager.page
    .getByRole('grid', { name: 'Orders waiting for approval' })
    .getByRole('row')
    .filter({ hasText: number })
    .getByRole('link', { name: number })
    .click();
  await manager.page.getByRole('button', { name: 'Approve' }).click();
  await expect(manager.page.getByText('Approved', { exact: true }).first()).toBeVisible();
  await status(page, id, 'Approved');

  // The south picker, on a phone: claims the list, scans every line, packs and ships.
  const picker = await signedIn(browser, 'warehouse2@suki.test', process.env.DEMO_PASSWORD ?? 'password', true);
  const phone = picker.page;
  await phone.goto('/pick-lists?tab=unclaimed');
  const card = phone.getByRole('list', { name: 'To claim' }).getByRole('listitem').filter({ hasText: number });
  await card.getByRole('button', { name: `Claim ${number}` }).click();
  await expect(phone.getByText('Assigned to you.')).toBeVisible();
  const listId = Number(phone.url().split('/').pop());
  const lines = (await (await apiAs(phone)).get(`/pick-lists/${listId}`)).data.lines as {
    barcode: string;
    qty_to_pick: number;
  }[];
  for (const line of lines) {
    await phone.getByLabel('Barcode').fill(line.barcode);
    const howMany = phone.getByRole('textbox', { name: 'How many' });
    await howMany.fill(String(line.qty_to_pick));
    await howMany.press('Tab'); // the number commits on blur
    await phone.getByLabel('Barcode').press('Enter');
  }
  await phone.getByRole('button', { name: `Pack ${number}` }).click();
  await phone.getByRole('button', { name: `Ship ${number}` }).click();
  await expect(phone.getByText(`${number} has shipped.`)).toBeVisible();
  await picker.close();
  await status(page, id, 'Shipped');

  // The manager invoices it.
  await manager.page.goto(`/orders/${id}`);
  await manager.page.getByRole('button', { name: 'Invoice order' }).click();
  await expect(manager.page).toHaveURL(/\/invoices\/\d+$/);
  const invoice = (await manager.page.getByRole('heading', { level: 1 }).innerText()).replace(/^Invoice\s*/, '').trim();
  await manager.close();

  // The buyer sees the order invoiced, and its invoice.
  await status(page, id, 'Invoiced');
  await page.getByRole('link', { name: `Invoice ${invoice}` }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Invoice ${invoice}`);
  await expect(page.getByRole('link', { name: number })).toBeVisible();
  expect(await axe(page)).toEqual([]);
  await buyer.close();
});
