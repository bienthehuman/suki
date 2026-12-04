import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Page, PriceList, PriceListItem, Product, Warehouse } from './types';

/** The admin's catalog: every product, for sale or not, at its base price. */
export function useAdminProducts(search: string) {
  return useInfiniteQuery({
    queryKey: ['products', 'admin', search],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (search !== '') params.set('search', search);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Product>>('GET', `/products?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
    // The rows stay while a new search loads, so a dialog opened from one isn't swept away.
    placeholderData: keepPreviousData,
  });
}

export type ProductInput = {
  sku: string;
  barcode: string;
  name: string;
  unit: string;
  base_price: number;
  reorder_point: number;
  is_active?: boolean;
};

/** Add a product (POST) or change one (PUT, every field including is_active). Never deleted. */
export function useSaveProduct() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, input }: { id: number | null; input: ProductInput }) =>
      (await api<{ data: Product }>(id === null ? 'POST' : 'PUT', id === null ? '/products' : `/products/${id}`, input))
        .data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['products'] }),
  });
}

export function usePriceLists() {
  return useQuery({
    queryKey: ['price-lists'],
    queryFn: async () => (await api<Page<PriceList>>('GET', '/price-lists?limit=100')).data,
  });
}

export function useSavePriceList() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, name, is_active }: { id: number | null; name: string; is_active?: boolean }) =>
      (
        await api<{ data: PriceList }>(
          id === null ? 'POST' : 'PUT',
          id === null ? '/price-lists' : `/price-lists/${id}`,
          id === null ? { name } : { name, is_active },
        )
      ).data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['price-lists'] }),
  });
}

export function usePriceListItems(id: number) {
  return useInfiniteQuery({
    queryKey: ['price-lists', id, 'items'],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) =>
      api<Page<PriceListItem>>(
        'GET',
        `/price-lists/${id}/items?limit=100${pageParam === null ? '' : `&cursor=${pageParam}`}`,
      ),
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

/** Add a tier, change its price, or remove it. Orders already submitted keep their prices (test 4). */
export function useItemChanges(listId: number) {
  const client = useQueryClient();
  const done = () => void client.invalidateQueries({ queryKey: ['price-lists', listId, 'items'] });
  return {
    add: useMutation({
      mutationFn: (input: { product_id: number; min_qty: number; unit_price: number }) =>
        api('POST', `/price-lists/${listId}/items`, input),
      onSuccess: done,
    }),
    reprice: useMutation({
      mutationFn: ({ item, unit_price }: { item: number; unit_price: number }) =>
        api('PUT', `/price-lists/${listId}/items/${item}`, { unit_price }),
      onSuccess: done,
    }),
    remove: useMutation({
      mutationFn: (item: number) => api('DELETE', `/price-lists/${listId}/items/${item}`),
      onSuccess: done,
    }),
  };
}

export function useSaveWarehouse() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      input,
    }: {
      id: number | null;
      input: { code: string; name: string; is_active?: boolean };
    }) =>
      (
        await api<{ data: Warehouse }>(
          id === null ? 'POST' : 'PUT',
          id === null ? '/warehouses' : `/warehouses/${id}`,
          input,
        )
      ).data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['warehouses'] }),
  });
}
