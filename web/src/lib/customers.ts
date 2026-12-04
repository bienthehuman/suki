import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Customer, Page } from './types';

/** The customers the user may see: all for managers and admins, their own for a rep (docs/RBAC.md). */
export function useCustomers(search: string, onHold: boolean) {
  return useInfiniteQuery({
    queryKey: ['customers', 'list', search, onHold],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (search !== '') params.set('search', search);
      if (onHold) params.set('on_hold', '1');
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Customer>>('GET', `/customers?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

/** One customer with their credit as it stands now (limit, exposure, available). */
export function useCustomer(id: number) {
  return useQuery({
    queryKey: ['customers', 'one', id],
    queryFn: async () => (await api<{ data: Customer }>('GET', `/customers/${id}`)).data,
  });
}

/** Put on hold, or release, with the reason the API requires. Audited by the API. */
export function useHold(id: number, action: 'hold' | 'release-hold') {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (reason: string) =>
      (await api<{ data: Customer }>('POST', `/customers/${id}/${action}`, { reason })).data,
    onSuccess: (customer) => {
      client.setQueryData(['customers', 'one', id], customer);
      void client.invalidateQueries({ queryKey: ['customers', 'list'] });
    },
  });
}
