import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { OrderReturn, Page, Returnable, ReturnStatus } from './types';

/** Returns the user may see (their warehouse's, or all for a sales manager), newest first. */
export function useReturns(status: ReturnStatus | null) {
  return useInfiniteQuery({
    queryKey: ['returns', 'list', status],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (status !== null) params.set('status', status);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<OrderReturn>>('GET', `/returns?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

export function useReturn(id: number) {
  return useQuery({
    queryKey: ['returns', 'one', id],
    queryFn: async () => (await api<{ data: OrderReturn }>('GET', `/returns/${id}`)).data,
  });
}

/** A shipped order of the user's warehouse, by number; nothing is asked until there is one. */
export function useReturnable(orderNumber: string | null) {
  return useQuery({
    queryKey: ['returns', 'returnable', orderNumber],
    enabled: orderNumber !== null,
    retry: false,
    queryFn: async () =>
      (
        await api<{ data: Returnable }>(
          'GET',
          `/returns/returnable?${new URLSearchParams({ order_number: orderNumber ?? '' }).toString()}`,
        )
      ).data,
  });
}

/** Warehouse staff record what came back. Nothing moves until a sales manager approves. */
export function useRecordReturn() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (input: { orderId: number; reason: string; lines: { product_id: number; qty: number }[] }) =>
      (
        await api<{ data: OrderReturn }>('POST', `/orders/${input.orderId}/returns`, {
          reason: input.reason,
          lines: input.lines,
        })
      ).data,
    onSuccess: (r) => {
      client.setQueryData(['returns', 'one', r.id], r);
      void client.invalidateQueries({ queryKey: ['returns', 'list'] });
      void client.invalidateQueries({ queryKey: ['returns', 'returnable'] });
    },
  });
}

/** A sales manager approves (the goods go back on the shelf) or rejects with a reason. */
export function useReturnSteps(id: number) {
  const client = useQueryClient();
  const done = (r: OrderReturn) => {
    client.setQueryData(['returns', 'one', id], r);
    void client.invalidateQueries({ queryKey: ['returns', 'list'] });
    void client.invalidateQueries({ queryKey: ['stock'] });
  };

  return {
    approve: useMutation({
      mutationFn: async () => (await api<{ data: OrderReturn }>('POST', `/returns/${id}/approve`)).data,
      onSuccess: done,
    }),
    reject: useMutation({
      mutationFn: async (reason: string) =>
        (await api<{ data: OrderReturn }>('POST', `/returns/${id}/reject`, { reason })).data,
      onSuccess: done,
    }),
  };
}
