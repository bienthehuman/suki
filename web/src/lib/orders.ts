import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import { can, type User } from './auth';
import type { Order, OrderStatus, OrderSummary, Page } from './types';

/** Newest first; the API scopes the list to what the user may see (docs/RBAC.md). */
export function useOrders(status: OrderStatus | null, customerId: number | null) {
  return useInfiniteQuery({
    queryKey: ['orders', 'list', status, customerId],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (status !== null) params.set('status', status);
      if (customerId !== null) params.set('customer_id', String(customerId));
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<OrderSummary>>('GET', `/orders?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

export function useOrder(id: number) {
  return useQuery({
    queryKey: ['orders', 'one', id],
    queryFn: async () => (await api<{ data: Order }>('GET', `/orders/${id}`)).data,
  });
}

/** Approve or reject a pending order (a sales manager's decision, docs/LIFECYCLE.md). */
export function useDecision(id: number) {
  const client = useQueryClient();
  const done = (order: Order) => {
    client.setQueryData(['orders', 'one', id], order);
    void client.invalidateQueries({ queryKey: ['orders', 'list'] });
    void client.invalidateQueries({ queryKey: ['customers'] }); // exposure changes on reject
    void client.invalidateQueries({ queryKey: ['orders', 'history', id] });
  };

  return {
    approve: useMutation({
      mutationFn: async () => (await api<{ data: Order }>('POST', `/orders/${id}/approve`)).data,
      onSuccess: done,
    }),
    reject: useMutation({
      mutationFn: async (reason: string) =>
        (await api<{ data: Order }>('POST', `/orders/${id}/reject`, { reason })).data,
      onSuccess: done,
    }),
  };
}

export function useCancelOrder(id: number) {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (reason: string) => (await api<{ data: Order }>('POST', `/orders/${id}/cancel`, { reason })).data,
    onSuccess: (order) => {
      client.setQueryData(['orders', 'one', id], order);
      void client.invalidateQueries({ queryKey: ['orders', 'list'] });
      void client.invalidateQueries({ queryKey: ['cart'] }); // a cancelled draft was someone's cart
      void client.invalidateQueries({ queryKey: ['orders', 'history', id] });
    },
  });
}

/**
 * Whether to offer Cancel (docs/LIFECYCLE.md): the owner until picking starts, a sales
 * manager or admin until it ships. The API decides in the end; this only avoids offering
 * a button that can't work.
 */
export function canCancel(user: User, status: OrderStatus): boolean {
  if (can(user, 'orders.cancel_any'))
    return ['draft', 'pending_approval', 'approved', 'picking', 'packed'].includes(status);
  if (can(user, 'orders.cancel_own')) return ['draft', 'pending_approval', 'approved'].includes(status);
  return false;
}

export const ORDER_STATUSES: OrderStatus[] = [
  'draft',
  'pending_approval',
  'approved',
  'picking',
  'packed',
  'shipped',
  'invoiced',
  'cancelled',
  'rejected',
];
