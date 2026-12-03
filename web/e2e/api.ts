import type { Page } from '@playwright/test';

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
    post: (path: string, data: unknown) => page.request.post(`/api/v1${path}`, { data, headers }),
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
