import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { useProducts } from './catalog';

const json = (body: unknown) =>
  new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });

afterEach(() => vi.unstubAllGlobals());

it('keeps the rows while a new search loads, but not when the customer changes', async () => {
  const answered: string[] = [];
  let finish: () => void = () => undefined;
  vi.stubGlobal(
    'fetch',
    vi.fn((url: string) => {
      const page = json({ data: [{ id: answered.length + 1, sku: url }], meta: { next_cursor: null } });
      if (answered.push(url) === 1) return Promise.resolve(page);
      return new Promise<Response>((resolve) => (finish = () => resolve(page))); // later reads are slow
    }),
  );
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
  );
  const { result, rerender } = renderHook(
    ({ search, customer }: { search: string; customer: number | null }) => useProducts(search, customer),
    { wrapper, initialProps: { search: '', customer: 1 } },
  );
  await waitFor(() => expect(result.current.data?.pages[0]?.data).toHaveLength(1));

  rerender({ search: 'rice', customer: 1 });
  await waitFor(() => expect(answered).toHaveLength(2));
  expect(result.current.isPlaceholderData).toBe(true);
  expect(result.current.data?.pages[0]?.data[0]?.id).toBe(1); // the old rows, still there to press

  rerender({ search: 'rice', customer: 2 });
  await waitFor(() => expect(answered).toHaveLength(3));
  expect(result.current.data).toBeUndefined(); // another customer's prices are never shown
  finish();
  await waitFor(() => expect(result.current.data?.pages[0]?.data[0]?.id).toBe(3));
});
