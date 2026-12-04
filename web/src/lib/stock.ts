import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, ApiProblem } from './api';
import type { Page, Product, StockLevel, Warehouse } from './types';

/** Stock in the user's warehouse (every warehouse for other staff), by product. */
export function useStockLevels(search: string, belowReorder: boolean) {
  return useInfiniteQuery({
    queryKey: ['stock', 'levels', search, belowReorder],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (search !== '') params.set('search', search);
      if (belowReorder) params.set('below_reorder', '1');
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<StockLevel>>('GET', `/stock-levels?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

/** Every warehouse, to name them: staff only (docs/API.md). */
export function useWarehouses() {
  return useQuery({
    queryKey: ['warehouses'],
    queryFn: async () => (await api<Page<Warehouse>>('GET', '/warehouses?limit=100')).data,
    staleTime: 10 * 60_000,
  });
}

/**
 * The product a scanned or typed code means: its barcode first, then a search that
 * finds exactly one by SKU or name. Null when nothing, or more than one, matches.
 */
export async function findProduct(code: string): Promise<Product | null> {
  const trimmed = code.trim();
  if (trimmed === '') return null;
  try {
    return (await api<{ data: Product }>('GET', `/products/by-barcode/${encodeURIComponent(trimmed)}`)).data;
  } catch (e) {
    if (!(e instanceof ApiProblem) || e.status !== 404) throw e;
  }
  const found = (await api<Page<Product>>('GET', `/products?search=${encodeURIComponent(trimmed)}&limit=2`)).data;
  const exact = found.find((p) => p.sku === trimmed.toUpperCase());
  return exact ?? (found.length === 1 ? (found[0] ?? null) : null);
}

/** Post a receipt or a count for the user's own warehouse. Both answer with the movements made. */
export function useStockPost(kind: 'stock-receipts' | 'stock-counts') {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (lines: { product_id: number; qty: number }[]) =>
      (await api<{ data: { id: number; qty: number }[] }>('POST', `/${kind}`, { lines })).data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['stock'] }),
  });
}
