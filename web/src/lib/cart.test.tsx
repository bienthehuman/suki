import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cartKey, useCart, useSetCart } from './cart';
import type { Order } from './types';

const order = (qty: number, version: number): Order => ({
  id: 7,
  number: 'SO-2026-000007',
  customer_id: 1,
  warehouse_id: 1,
  customer_name: 'Demo Customer',
  status: 'draft',
  version,
  subtotal: null,
  total: null,
  placed_by: 1,
  submitted_at: null,
  approved_at: null,
  shipped_at: null,
  cancelled_at: null,
  rejection_reason: null,
  cancellation_reason: null,
  invoice: null,
  lines: [{ product_id: 1, sku: 'RICE-101', name: 'Rice', unit: 'sack', qty, unit_price: null, line_total: null }],
});
const json = (body: unknown) =>
  new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });

afterEach(() => vi.unstubAllGlobals());

it('keeps a change when a cart read that started before it finishes after it', async () => {
  let finishOldRead: (r: Response) => void = () => undefined;
  const fetch = vi.fn((url: string, init?: RequestInit) => {
    if (url.startsWith('/api/v1/orders?status=draft')) return Promise.resolve(json({ data: [{ id: 7 }], meta: {} }));
    if (url === '/api/v1/orders/7') return new Promise<Response>((resolve) => (finishOldRead = resolve)); // slow
    if (init?.method === 'PUT') return Promise.resolve(json({ data: order(14, 2) }));
    return Promise.resolve(new Response(null, { status: 204 }));
  });
  vi.stubGlobal('fetch', fetch);
  document.cookie = 'XSRF-TOKEN=t';

  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  client.setQueryData(cartKey(null), order(1, 1));
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
  );
  const { result } = renderHook(() => ({ cart: useCart(null), set: useSetCart(null) }), { wrapper });

  act(() => void client.invalidateQueries({ queryKey: cartKey(null) }));
  await waitFor(() => expect(fetch.mock.calls.some(([url]) => url === '/api/v1/orders/7')).toBe(true)); // a read is in flight
  await act(async () => {
    await result.current.set.mutateAsync((lines) => ({ ...lines, 1: 14 }));
  });
  await act(async () => finishOldRead(json({ data: order(1, 1) }))); // the old answer arrives last

  await waitFor(() => expect(result.current.cart.data?.lines[0]?.qty).toBe(14));
  await new Promise((r) => setTimeout(r, 50));
  expect(client.getQueryData<Order>(cartKey(null))?.lines[0]?.qty).toBe(14);
});
