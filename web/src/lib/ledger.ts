import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { MovementType, Page, StockMovement } from './types';

/** One product's movements, oldest first: the ledger that explains its stock (test 7). */
export function useMovements(productId: number) {
  return useInfiniteQuery({
    queryKey: ['stock', 'movements', productId],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) =>
      api<Page<StockMovement>>(
        'GET',
        `/stock-movements?product_id=${productId}&limit=50${pageParam === null ? '' : `&cursor=${pageParam}`}`,
      ),
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

/** An admin's corrections (docs/DATA_MODEL.md › Correction paths). Both post a new movement; nothing is edited. */
export function useCorrections() {
  const client = useQueryClient();
  const done = () => void client.invalidateQueries({ queryKey: ['stock'] });
  return {
    adjust: useMutation({
      mutationFn: (input: { warehouse_id: number; product_id: number; qty: number; reason: string }) =>
        api('POST', '/stock-adjustments', input),
      onSuccess: done,
    }),
    reverse: useMutation({
      mutationFn: ({ movement, reason }: { movement: number; reason: string }) =>
        api('POST', `/stock-movements/${movement}/reverse`, { reason }),
      onSuccess: done,
    }),
  };
}

export const MOVEMENT_LABELS: Record<MovementType, string> = {
  receipt: 'Received',
  shipment: 'Shipped',
  return: 'Returned',
  adjustment: 'Adjusted',
  count: 'Counted',
  transfer_out: 'Transferred out',
  transfer_in: 'Transferred in',
};

/** Only these can be reversed (the API refuses the rest): goods that left on an order or a transfer go back by a return or another transfer. */
export const REVERSIBLE: MovementType[] = ['receipt', 'adjustment', 'count'];
