import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { api } from './api';
import type { Role } from './auth';
import type { AuditLogEntry, OrderEvent, Page } from './types';

/** What happened to an order, oldest first. Refetched with the order, since every step adds to it. */
export function useOrderHistory(orderId: number) {
  return useQuery({
    queryKey: ['orders', 'history', orderId],
    queryFn: async () => (await api<{ data: OrderEvent[] }>('GET', `/orders/${orderId}/history`)).data,
  });
}

export type AuditFilters = { subjectType: string | null; subjectId: string; action: string };

/** The raw audit log, newest first (admins). */
export function useAuditLogs(filters: AuditFilters) {
  return useInfiniteQuery({
    queryKey: ['audit-logs', filters],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '50' });
      if (filters.subjectType !== null) params.set('subject_type', filters.subjectType);
      if (/^\d+$/.test(filters.subjectId)) params.set('subject_id', filters.subjectId);
      if (filters.action !== '') params.set('action', filters.action);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<AuditLogEntry>>('GET', `/audit-logs?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

const ROLE_LABELS: Record<Role, string> = {
  admin: 'An admin',
  sales_manager: 'A sales manager',
  sales_rep: 'A sales rep',
  warehouse: 'The warehouse',
  customer: 'A buyer',
};

/** Who did it: their name, or their role when the viewer may not see names. */
export function eventActor(e: OrderEvent): string {
  if (e.actor_name !== null) return e.actor_name;
  return e.actor_role === null ? 'Suki' : ROLE_LABELS[e.actor_role];
}

/** What happened, in a sentence fragment after the actor: "approved it". */
export function eventText(e: OrderEvent): string {
  const ref = e.reference ?? '';
  switch (e.action) {
    case 'order.created':
      return 'started the order';
    case 'order.lines_replaced':
      return 'changed the lines';
    case 'order.warehouse_changed':
      return 'changed the warehouse';
    case 'order.submitted':
      return e.to === 'approved' ? 'submitted it, within credit' : 'submitted it; it waits for approval';
    case 'order.approved':
      return 'approved it';
    case 'order.rejected':
      return 'rejected it';
    case 'order.cancelled':
      return 'cancelled it';
    case 'order.picking':
      return 'started picking';
    case 'order.unpacked':
      return 'unpacked it to fix a pick';
    case 'order.packed':
      return 'packed it';
    case 'order.shipped':
      return 'shipped it';
    case 'order.invoiced':
      return `invoiced it as ${ref}`;
    case 'invoice.paid':
      return `marked ${ref} paid`;
    case 'invoice.unpaid':
      return `marked ${ref} unpaid`;
    case 'invoice.voided':
      return `voided ${ref}`;
    case 'pick_list.claimed':
      return 'took the pick list';
    case 'pick_list.assigned':
      return ref === '' ? 'assigned the pick list' : `gave the pick list to ${ref}`;
    case 'return.recorded':
      return `recorded return ${ref}`;
    case 'return.approved':
      return `approved return ${ref}`;
    case 'return.rejected':
      return `rejected return ${ref}`;
    default:
      return e.action;
  }
}
