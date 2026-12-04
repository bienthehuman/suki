import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Page, Transfer, TransferStatus } from './types';

/** Transfers leaving or arriving at the user's warehouse (all of them for an admin), newest first. */
export function useTransfers(status: TransferStatus | null) {
  return useInfiniteQuery({
    queryKey: ['transfers', 'list', status],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (status !== null) params.set('status', status);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Transfer>>('GET', `/transfers?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

export function useTransfer(id: number) {
  return useQuery({
    queryKey: ['transfers', 'one', id],
    queryFn: async () => (await api<{ data: Transfer }>('GET', `/transfers/${id}`)).data,
  });
}

/** Ship from the source, or receive at the destination (docs/LIFECYCLE.md › Stock transfers). */
export function useTransferSteps(id: number) {
  const client = useQueryClient();
  const done = (t: Transfer) => {
    client.setQueryData(['transfers', 'one', id], t);
    void client.invalidateQueries({ queryKey: ['transfers', 'list'] });
    void client.invalidateQueries({ queryKey: ['stock'] });
  };

  return {
    ship: useMutation({
      mutationFn: async () => (await api<{ data: Transfer }>('POST', `/transfers/${id}/ship`)).data,
      onSuccess: done,
    }),
    cancel: useMutation({
      mutationFn: async (reason: string) =>
        (await api<{ data: Transfer }>('POST', `/transfers/${id}/cancel`, { reason })).data,
      onSuccess: done,
    }),
    receive: useMutation({
      mutationFn: async (lines: { product_id: number; qty: number; reason?: string }[]) =>
        (await api<{ data: Transfer }>('POST', `/transfers/${id}/receive`, { lines })).data,
      onSuccess: done,
    }),
  };
}

/** An admin plans a transfer. It reserves nothing: shipping checks what is there (D22). */
export function usePlanTransfer() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (input: {
      from_warehouse_id: number;
      to_warehouse_id: number;
      lines: { product_id: number; qty: number }[];
    }) => (await api<{ data: Transfer }>('POST', '/transfers', input)).data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['transfers', 'list'] }),
  });
}
