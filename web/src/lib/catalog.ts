import { useInfiniteQuery } from '@tanstack/react-query';
import { api } from './api';
import type { Page, Product } from './types';

/** The catalog with the prices and availability that apply to this customer (docs/API.md). */
export function useProducts(search: string, customerId: number | null, enabled = true) {
  return useInfiniteQuery({
    queryKey: ['products', search, customerId],
    enabled,
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (search !== '') params.set('search', search);
      if (customerId !== null) params.set('customer_id', String(customerId));
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Product>>('GET', `/products?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}
