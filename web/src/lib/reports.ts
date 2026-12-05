import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import type { AgingReport, LowStockRow, SalesReport, StalePendingRow } from './types';

/** Sales by customer for each month from `from` to `to` ("2026-01"); the API's default range when null. */
export function useSalesReport(from: string | null, to: string | null) {
  return useQuery({
    queryKey: ['reports', 'sales', from, to],
    queryFn: () => {
      const params = new URLSearchParams();
      if (from !== null) params.set('from', from);
      if (to !== null) params.set('to', to);
      return api<SalesReport>('GET', `/reports/sales-by-customer?${params.toString()}`);
    },
    placeholderData: (previous) => previous,
  });
}

export function useAgingReport() {
  return useQuery({ queryKey: ['reports', 'ar-aging'], queryFn: () => api<AgingReport>('GET', '/reports/ar-aging') });
}

/** Low stock in every active warehouse, or one. */
export function useLowStockReport(warehouseId: number | null) {
  return useQuery({
    queryKey: ['reports', 'low-stock', warehouseId],
    queryFn: () =>
      api<{ data: LowStockRow[] }>(
        'GET',
        `/reports/low-stock${warehouseId === null ? '' : `?warehouse_id=${warehouseId}`}`,
      ),
    placeholderData: (previous) => previous,
  });
}

/** Orders waiting for approval at least this many hours. */
export function useStalePendingReport(hours: number) {
  return useQuery({
    queryKey: ['reports', 'stale-pending', hours],
    queryFn: () =>
      api<{ data: StalePendingRow[]; meta: { hours: number } }>('GET', `/reports/stale-pending?hours=${hours}`),
    placeholderData: (previous) => previous,
  });
}

/** 49 → "2 days 1 hour": how long an order has waited. */
export function waited(hours: number): string {
  const days = Math.floor(hours / 24);
  const rest = hours % 24;
  const part = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
  if (days === 0) return part(rest, 'hour');
  return rest === 0 ? part(days, 'day') : `${part(days, 'day')} ${part(rest, 'hour')}`;
}

/** "2026-03" → "Mar 2026", the way the tables head their columns. */
export function monthLabel(month: string): string {
  const [year, m] = month.split('-').map(Number);
  return new Intl.DateTimeFormat('en-PH', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(
    new Date(Date.UTC(year ?? 2000, (m ?? 1) - 1, 1)),
  );
}

/** The last `count` months up to this one in Manila, newest first: the choices for a range. */
export function recentMonths(count: number, now = new Date()): string[] {
  const manila = new Date(now.getTime() + 8 * 3600_000);
  const out: string[] = [];
  for (let i = 0; i < count; i++) {
    const d = new Date(Date.UTC(manila.getUTCFullYear(), manila.getUTCMonth() - i, 1));
    out.push(`${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`);
  }
  return out;
}
