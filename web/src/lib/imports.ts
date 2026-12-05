import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { ImportRun, Page } from './types';

const running = (r: ImportRun) => r.status === 'pending' || r.status === 'running';

/** The latest imports, newest first. Polled while one is still running, so the counts move. */
export function useImports() {
  return useQuery({
    queryKey: ['imports'],
    queryFn: () => api<Page<ImportRun>>('GET', '/imports?limit=10'),
    refetchInterval: (query) => (query.state.data?.data.some(running) ? 1000 : false),
  });
}

/** Uploads a product CSV; the worker imports it. */
export function useImportProducts() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (file: File) => {
      const form = new FormData();
      form.append('file', file);
      return (await api<{ data: ImportRun }>('POST', '/imports/products', form)).data;
    },
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['imports'] });
      // New and changed products show on the catalog screens.
      void client.invalidateQueries({ queryKey: ['products'] });
    },
  });
}

/** The header and one example row, for people starting from nothing. */
export const TEMPLATE =
  'sku,barcode,name,unit,base_price,reorder_point\r\nRICE-901,4800000000901,"Example rice, 25 kg",sack,1250.00,20\r\n';
