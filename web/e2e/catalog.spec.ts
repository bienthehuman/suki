import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { session } from './roles';

// The cart is the company's draft order, so each project orders for its own company:
// desktop for the demo customer, phone for Alon Minimart. Tests in a project run in order.
test.describe.configure({ mode: 'serial' });

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/**
 * The API as this page's signed-in user. Sanctum recognises the web app by its Referer
 * (a same-origin GET has no Origin), and writes need the XSRF token.
 */
async function apiAs(page: Page) {
  const headers = {
    Referer: page.url(),
    Accept: 'application/json',
    'X-XSRF-TOKEN': decodeURIComponent(
      (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '',
    ),
  };
  return {
    get: async (path: string) => (await page.request.get(`/api/v1${path}`, { headers })).json(),
    post: (path: string, data: unknown) => page.request.post(`/api/v1${path}`, { data, headers }),
  };
}

/** Cancels whatever the test left, a draft or a submitted order, so reruns start clean. */
async function cleanUp(page: Page, customerId?: string | null) {
  const api = await apiAs(page);
  const filter = customerId ? `&customer_id=${customerId}` : '';
  for (const status of ['draft', 'approved', 'pending_approval']) {
    for (const o of (await api.get(`/orders?status=${status}${filter}`)).data) {
      await api.post(`/orders/${o.id}/cancel`, { reason: 'e2e clean-up' });
    }
  }
}

/** The cart: beside the catalog from 1280px, on its own page on a phone. */
async function openCart(page: Page, isMobile: boolean) {
  if (isMobile) await page.getByRole('link', { name: /^Order/ }).click();
  return isMobile ? page.getByRole('main') : page.getByRole('complementary', { name: 'Your order' });
}

test.describe('a buyer', () => {
  test.use({ storageState: ({ isMobile }, provide) => provide(session(isMobile ? 'customer2' : 'customer')) });

  test.beforeEach(async ({ page }) => {
    await page.goto('/catalog');
    await cleanUp(page);
    await page.reload();
  });

  test('sees their prices and stock, searches, and passes axe with a full cart', async ({ page, isMobile }) => {
    const table = page.getByRole(isMobile ? 'list' : 'grid', { name: 'Products' });
    await expect(table.getByText('RICE-101')).toBeVisible();
    await expect(
      page
        .getByText(/from 12/)
        .filter({ visible: true })
        .first(),
    ).toBeVisible();

    await page.getByRole('searchbox', { name: 'Search' }).fill('cooking oil');
    await expect(page).toHaveURL(/q=cooking/);
    await expect(table.getByText('RICE-101')).toBeHidden();
    await expect(table.getByText(/cooking oil/).first()).toBeVisible();

    await page.getByRole('button', { name: /^Add /, disabled: false }).first().click();
    const cart = await openCart(page, isMobile);
    await expect(cart.getByRole('list', { name: 'Order lines' }).getByRole('listitem')).toHaveCount(1);
    for (const scheme of ['light', 'dark'] as const) {
      await page.emulateMedia({ colorScheme: scheme });
      const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
      expect(
        violations.map((v) => v.id),
        scheme,
      ).toEqual([]);
    }
  });

  test('keeps the cart on the server, changes it, and submits it', async ({ page, isMobile }) => {
    await page.getByRole('searchbox', { name: 'Search' }).fill('RICE-1');
    await page.getByRole('button', { name: /^Add /, disabled: false }).first().click();
    await page.getByRole('button', { name: /^Add /, disabled: false }).first().click();
    let cart = await openCart(page, isMobile);
    const lines = cart.getByRole('list', { name: 'Order lines' }).getByRole('listitem');
    await expect(lines).toHaveCount(2);

    await page.reload(); // a server draft: still there
    cart = isMobile ? page.getByRole('main') : page.getByRole('complementary', { name: 'Your order' });
    await expect(lines).toHaveCount(2);

    await cart
      .getByRole('group')
      .first()
      .getByRole('button', { name: /Increase/i })
      .click();
    await expect(cart.getByRole('textbox').first()).toHaveValue('2');
    await cart
      .getByRole('button', { name: /^Remove / })
      .last()
      .click();
    await expect(lines).toHaveCount(1);

    await cart.getByRole('button', { name: 'Submit order' }).click();
    await expect(cart.getByText(/^Order SO-\d{4}-\d{6} submitted\.$/)).toBeVisible();
    await expect(cart.getByText(/₱[\d,]+\.\d\d/)).toBeVisible(); // the total, as the API formatted it
    await cleanUp(page);
  });

  test('fixes a line the warehouse is short of, from the error itself', async ({ page, isMobile }) => {
    await page.getByRole('searchbox', { name: 'Search' }).fill('RICE-101');
    await page.getByRole('button', { name: 'Add Bukang Liwayway rice, 5 kg' }).click();
    const available = Number(
      await (
        isMobile
          ? page.getByRole('list', { name: 'Products' }).getByRole('listitem').first().locator('dd').nth(3)
          : page.getByRole('grid', { name: 'Products' }).getByRole('row').nth(1).getByRole('gridcell').nth(2)
      ) // the product name is the row header, not a cell
        .innerText(),
    );
    expect(available).toBeGreaterThan(0);

    const cart = await openCart(page, isMobile);
    const qty = cart.getByRole('textbox', { name: 'Quantity of Bukang Liwayway rice, 5 kg' });
    await qty.fill(String(available + 5));
    await qty.press('Enter');
    await expect(qty).toHaveValue(String(available + 5));
    await expect(page.getByRole('button', { name: 'Submit order' })).toBeEnabled();

    await cart.getByRole('button', { name: 'Submit order' }).click();
    await expect(cart.getByText(`Only ${available} available.`)).toBeVisible();
    await cart.getByRole('button', { name: `Set to ${available}` }).click();
    await expect(qty).toHaveValue(String(available));

    await cart.getByRole('button', { name: 'Submit order' }).click();
    await expect(cart.getByText(/submitted\.$/)).toBeVisible();
    await cleanUp(page);
  });
});

test.describe('an emptied cart', () => {
  test.use({ storageState: ({ isMobile }, provide) => provide(session(isMobile ? 'customer2' : 'customer')) });

  test('cancels the draft, since an order needs at least one line', async ({ page, isMobile }) => {
    await page.goto('/catalog');
    await cleanUp(page);
    await page.reload();
    await page.getByRole('button', { name: /^Add /, disabled: false }).first().click();
    const cart = await openCart(page, isMobile);
    await expect(cart.getByRole('list', { name: 'Order lines' }).getByRole('listitem')).toHaveCount(1);

    await cart.getByRole('button', { name: /^Remove / }).click();
    await expect(cart.getByText('Your order is empty.')).toBeVisible();
    await page.reload();
    await expect(page.getByText('Your order is empty.').filter({ visible: true })).toBeVisible();
    expect((await (await apiAs(page)).get('/orders?status=draft')).data).toEqual([]);
  });
});

test.describe('a sales rep', () => {
  test.use({ storageState: session('sales_rep') });

  test("chooses a customer first, then orders at that customer's prices", async ({ page, isMobile }) => {
    test.skip(isMobile, 'the rep flow is a desktop task');
    await page.goto('/catalog');
    await expect(page.getByText('Choose a customer to order for.')).toBeVisible();

    await page.getByRole('combobox', { name: 'Ordering for' }).fill('Balintawak');
    await page.getByRole('option', { name: /Balintawak Wholesale/ }).click();
    await expect(page).toHaveURL(/customer=\d+/);
    const customerId = new URL(page.url()).searchParams.get('customer');
    await cleanUp(page, customerId);
    await page.reload();
    await expect(page.getByRole('grid', { name: 'Products' }).getByText('RICE-101')).toBeVisible();

    await page.getByRole('button', { name: 'Add Bukang Liwayway rice, 5 kg' }).click();
    const cart = page.getByRole('complementary', { name: 'Your order' });
    await expect(cart.getByRole('list', { name: 'Order lines' }).getByRole('listitem')).toHaveCount(1);
    const draft = (await (await apiAs(page)).get(`/orders?status=draft&customer_id=${customerId}`)).data[0];
    expect(draft.customer_name).toBe('Balintawak Wholesale');
    await cleanUp(page, customerId);
  });
});
