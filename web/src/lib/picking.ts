import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Page, PickList } from './types';

export type ListFilter = { assigned?: 'me' | 'none'; status?: PickList['status'] };

/** Pick lists in the user's warehouse (all warehouses for a manager or admin), newest first. */
export function usePickLists(filter: ListFilter) {
  return useInfiniteQuery({
    queryKey: ['pick-lists', 'list', filter],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (filter.assigned !== undefined) params.set('assigned', filter.assigned);
      if (filter.status !== undefined) params.set('status', filter.status);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<PickList>>('GET', `/pick-lists?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

export function usePickList(id: number) {
  return useQuery({
    queryKey: ['pick-lists', 'one', id],
    queryFn: async () => (await api<{ data: PickList }>('GET', `/pick-lists/${id}`)).data,
  });
}

/**
 * Every step a picker takes on one list. Each answers with the list as it now stands,
 * which replaces the cached one; the lists of lists are refreshed behind it.
 */
export function usePicking(list: Pick<PickList, 'id' | 'order_id'>) {
  const client = useQueryClient();
  const done = (fresh: PickList) => {
    client.setQueryData(['pick-lists', 'one', list.id], fresh);
    void client.invalidateQueries({ queryKey: ['pick-lists', 'list'] });
    void client.invalidateQueries({ queryKey: ['orders'] });
  };
  const post = async (path: string, body?: unknown) => (await api<{ data: PickList }>('POST', path, body)).data;

  return {
    claim: useMutation({ mutationFn: () => post(`/pick-lists/${list.id}/claim`), onSuccess: done }),
    pick: useMutation({
      mutationFn: ({ line, barcode, qty }: { line: number; barcode: string; qty: number }) =>
        post(`/pick-lists/${list.id}/lines/${line}/pick`, { barcode, qty }),
      onSuccess: done,
    }),
    unpick: useMutation({
      mutationFn: (line: number) => post(`/pick-lists/${list.id}/lines/${line}/unpick`),
      onSuccess: done,
    }),
    pack: useMutation({ mutationFn: () => post(`/orders/${list.order_id}/pack`), onSuccess: done }),
    unpack: useMutation({ mutationFn: () => post(`/orders/${list.order_id}/unpack`), onSuccess: done }),
    ship: useMutation({ mutationFn: () => post(`/orders/${list.order_id}/ship`), onSuccess: done }),
    /** A manager gives the list to a picker, taking it from whoever had it. */
    assign: useMutation({
      mutationFn: (userId: number) => post(`/pick-lists/${list.id}/assign`, { user_id: userId }),
      onSuccess: done,
    }),
  };
}

/** Who a list can be given to: its warehouse's active staff. Managers and admins only. */
export function usePickers(listId: number, enabled: boolean) {
  return useQuery({
    queryKey: ['pick-lists', 'pickers', listId],
    queryFn: async () =>
      (await api<{ data: { id: number; name: string }[] }>('GET', `/pick-lists/${listId}/pickers`)).data,
    enabled,
  });
}

export const remaining = (l: { qty_to_pick: number; qty_picked: number }) => l.qty_to_pick - l.qty_picked;

/** "1 case", "6 cases": the catalog's units (case, sack, pack) all take an s. */
export const units = (n: number, unit: string) => `${n} ${n === 1 ? unit : `${unit}s`}`;
