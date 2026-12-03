import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, ApiProblem } from './api';
import type { Order, OrderSummary, Page } from './types';

/**
 * The cart is the customer's newest draft order, kept on the server (agreed for batch 2B).
 * It survives a reload and another device, and everyone at the company sees the same one.
 * `customerId` is null for a customer user: their own company.
 */
export const cartKey = (customerId: number | null) => ['cart', customerId ?? 'own'] as const;

const query = (customerId: number | null) => (customerId === null ? '' : `&customer_id=${customerId}`);

export function useCart(customerId: number | null, enabled = true) {
  return useQuery({
    queryKey: cartKey(customerId),
    enabled,
    queryFn: async (): Promise<Order | null> => {
      const drafts = await api<Page<OrderSummary>>('GET', `/orders?status=draft&limit=1${query(customerId)}`);
      const newest = drafts.data[0];
      return newest === undefined ? null : (await api<{ data: Order }>('GET', `/orders/${newest.id}`)).data;
    },
  });
}

/** productId => qty */
export type Lines = Record<number, number>;

export const linesOf = (order: Order | null | undefined): Lines =>
  Object.fromEntries((order?.lines ?? []).map((l) => [l.product_id, l.qty]));

const body = (lines: Lines) =>
  Object.entries(lines)
    .filter(([, qty]) => qty > 0)
    .map(([id, qty]) => ({ product_id: Number(id), qty }));

/**
 * Changes the cart. Changes run one after another (one mutation scope per cart), and
 * each reads the version from the cache when it runs, not when it was asked for, so a
 * burst of edits never sends a stale version. A draft can't be empty, so taking out
 * the last line cancels it.
 */
export function useSetCart(customerId: number | null) {
  const client = useQueryClient();
  const key = cartKey(customerId);

  return useMutation({
    scope: { id: `cart:${customerId ?? 'own'}` },
    mutationFn: async (change: (lines: Lines) => Lines): Promise<Order | null> => {
      const current = client.getQueryData<Order | null>(key) ?? null;
      const next = body(change(linesOf(current)));

      if (current === null) {
        if (next.length === 0) return null;
        return (
          await api<{ data: Order }>('POST', '/orders', {
            lines: next,
            ...(customerId === null ? {} : { customer_id: customerId }),
          })
        ).data;
      }
      if (next.length === 0) {
        await api('POST', `/orders/${current.id}/cancel`, { reason: 'Cart emptied' });
        return null;
      }
      return (
        await api<{ data: Order }>('PUT', `/orders/${current.id}/lines`, { version: current.version, lines: next })
      ).data;
    },
    // A read that started before this change would land after it and show the old cart.
    onMutate: () => client.cancelQueries({ queryKey: key }),
    onSuccess: (order) => client.setQueryData(key, order),
    onError: (error) => {
      // Someone else changed the draft: show theirs. The page says what happened.
      if (error instanceof ApiProblem && error.slug === 'stale-draft') void client.invalidateQueries({ queryKey: key });
    },
  });
}

export function useSubmitCart(customerId: number | null) {
  const client = useQueryClient();
  const key = cartKey(customerId);

  return useMutation({
    scope: { id: `cart:${customerId ?? 'own'}` },
    mutationFn: async (): Promise<Order> => {
      const current = client.getQueryData<Order | null>(key);
      if (current == null)
        throw new ApiProblem(409, 'invalid-transition', 'Nothing to submit', 'The cart is empty.', {});
      return (await api<{ data: Order }>('POST', `/orders/${current.id}/submit`, { version: current.version })).data;
    },
    onMutate: () => client.cancelQueries({ queryKey: key }),
    onSuccess: () => {
      client.setQueryData(key, null); // submitted: no draft any more
      void client.invalidateQueries({ queryKey: ['orders'] });
    },
    onError: (error) => {
      if (error instanceof ApiProblem && error.slug === 'stale-draft') void client.invalidateQueries({ queryKey: key });
    },
  });
}
