import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Invoice, InvoiceStatus, Page } from './types';

/** Invoices the user may see, newest first: a buyer's own company's, a rep's own customers'. */
export function useInvoices(status: InvoiceStatus | null) {
  return useInfiniteQuery({
    queryKey: ['invoices', 'list', status],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (status !== null) params.set('status', status);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Invoice>>('GET', `/invoices?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
    placeholderData: keepPreviousData,
  });
}

export function useInvoice(id: number) {
  return useQuery({
    queryKey: ['invoices', 'one', id],
    queryFn: async () => (await api<{ data: Invoice }>('GET', `/invoices/${id}`)).data,
  });
}

/**
 * Marking paid or unpaid, and voiding (with a reason). Each answers with the invoice as it
 * now stands. Credit and the order change with it, so those are refreshed too.
 */
export function useInvoiceSteps(id: number) {
  const client = useQueryClient();
  const done = (invoice: Invoice) => {
    client.setQueryData(['invoices', 'one', id], invoice);
    void client.invalidateQueries({ queryKey: ['invoices', 'list'] });
    void client.invalidateQueries({ queryKey: ['orders'] });
    void client.invalidateQueries({ queryKey: ['customers'] });
  };
  const post = async (verb: string, body?: unknown) =>
    (await api<{ data: Invoice }>('POST', `/invoices/${id}/${verb}`, body)).data;

  return {
    markPaid: useMutation({ mutationFn: () => post('mark-paid'), onSuccess: done }),
    unmarkPaid: useMutation({ mutationFn: () => post('unmark-paid'), onSuccess: done }),
    void: useMutation({ mutationFn: (reason: string) => post('void', { reason }), onSuccess: done }),
  };
}

/** Invoice a shipped order. Answers with the new invoice. */
export function useInvoiceOrder(orderId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async () => (await api<{ data: Invoice }>('POST', `/orders/${orderId}/invoice`)).data,
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['orders'] });
      void client.invalidateQueries({ queryKey: ['invoices', 'list'] });
    },
  });
}

/** A signed link to the PDF, valid for a few minutes, which the browser then opens. */
export async function pdfLink(id: number): Promise<string> {
  return (await api<{ data: { url: string; expires_at: string } }>('GET', `/invoices/${id}/pdf`)).data.url;
}
