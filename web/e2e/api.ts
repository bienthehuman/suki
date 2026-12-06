import { randomUUID } from 'node:crypto';
import { expect, type Browser, type Page } from '@playwright/test';
import { session, type Account } from './roles';

/**
 * The API as this page's signed-in user. Sanctum recognises the web app by its Referer
 * (a same-origin GET has no Origin), and writes need the XSRF token.
 */
export async function apiAs(page: Page) {
  const headers = {
    Referer: page.url(),
    Accept: 'application/json',
    'X-XSRF-TOKEN': decodeURIComponent(
      (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '',
    ),
  };
  return {
    get: async (path: string) => (await page.request.get(`/api/v1${path}`, { headers })).json(),
    // Like the app, a fresh Idempotency-Key per POST (warehouse POSTs need one).
    post: (path: string, data: unknown) =>
      page.request.post(`/api/v1${path}`, { data, headers: { ...headers, 'Idempotency-Key': randomUUID() } }),
  };
}

/**
 * Cancels the company's drafts, so the cart starts empty. Submitted orders are left alone:
 * the seeded demo history must survive a test run (cancel your own with cancelOrder).
 */
export async function emptyCart(page: Page, customerId?: string | null) {
  const api = await apiAs(page);
  const filter = customerId ? `&customer_id=${customerId}` : '';
  for (const o of (await api.get(`/orders?status=draft${filter}`)).data) {
    await api.post(`/orders/${o.id}/cancel`, { reason: 'e2e clean-up' });
  }
}

/** Cancels one order the test submitted, found by its number. */
export async function cancelOrder(page: Page, number: string) {
  const api = await apiAs(page);
  const order = (await api.get('/orders?limit=20')).data.find((o: { number: string }) => o.number === number);
  if (order !== undefined) await api.post(`/orders/${order.id}/cancel`, { reason: 'e2e clean-up' });
}

/** Creates and submits an order through the API, for tests about what happens next. */
export async function submittedOrder(page: Page, lines: { product_id: number; qty: number }[], customerId?: number) {
  const api = await apiAs(page);
  const draft = (
    await (await api.post('/orders', { lines, ...(customerId ? { customer_id: customerId } : {}) })).json()
  ).data;
  return (await (await api.post(`/orders/${draft.id}/submit`, { version: draft.version })).json()).data as {
    id: number;
    number: string;
    status: string;
  };
}

/** A page signed in as another account, in its own context, with the API as that account. */
export async function as(browser: Browser, account: Account) {
  const context = await browser.newContext({ storageState: session(account) });
  const page = await context.newPage();
  await page.goto('/');
  return { page, api: await apiAs(page), close: () => context.close() };
}

/**
 * A rep's order for Kanto Central (main warehouse), approved within credit, then picked,
 * packed and shipped through the API. Use a product no other test orders.
 */
export async function shippedOrder(browser: Browser, sku: string, qty: number) {
  const rep = await as(browser, 'sales_rep');
  const kanto = (await rep.api.get('/customers?search=Kanto')).data[0].id as number;
  const product = (await rep.api.get(`/products?search=${sku}&customer_id=${kanto}`)).data[0].id as number;
  const order = await submittedOrder(rep.page, [{ product_id: product, qty }], kanto);
  await rep.close();
  expect(order.status).toBe('approved');

  const picker = await as(browser, 'warehouse');
  const list = (await picker.api.get('/pick-lists?status=open&limit=100')).data.find(
    (l: { order_number: string }) => l.order_number === order.number,
  );
  expect((await picker.api.post(`/pick-lists/${list.id}/claim`, {})).ok()).toBe(true);
  const lines = (await picker.api.get(`/pick-lists/${list.id}`)).data.lines as {
    id: number;
    barcode: string;
    qty_to_pick: number;
  }[];
  for (const line of lines) {
    const pick = { barcode: line.barcode, qty: line.qty_to_pick };
    expect((await picker.api.post(`/pick-lists/${list.id}/lines/${line.id}/pick`, pick)).ok()).toBe(true);
  }
  expect((await picker.api.post(`/orders/${order.id}/pack`, {})).ok()).toBe(true);
  expect((await picker.api.post(`/orders/${order.id}/ship`, {})).ok()).toBe(true);
  await picker.close();
  return { ...order, productId: product };
}
