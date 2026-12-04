import { keepPreviousData, useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { api } from './api';
import type { Role } from './auth';
import type { Account, Page } from './types';

/** Accounts, staff and buyers, searched by name or email and filtered by role. Admins only. */
export function useAccounts(search: string, role: Role | null) {
  return useInfiniteQuery({
    queryKey: ['users', search, role],
    initialPageParam: null as string | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ limit: '25' });
      if (search !== '') params.set('search', search);
      if (role !== null) params.set('role', role);
      if (pageParam !== null) params.set('cursor', pageParam);
      return api<Page<Account>>('GET', `/users?${params.toString()}`);
    },
    getNextPageParam: (last) => last.meta.next_cursor,
    // The rows stay while a new search loads, so a dialog opened from one isn't swept away.
    placeholderData: keepPreviousData,
  });
}

export type AccountInput = {
  name: string;
  email: string;
  role: Role;
  warehouse_id: number | null;
  /** Only when adding a buyer: their company, for good. */
  customer_id?: number | null;
  /** Required when adding; when changing, only to set a new one. */
  password?: string;
  is_active?: boolean;
};

/** Add an account (POST) or change one (PUT). Accounts are deactivated, never deleted. */
export function useSaveAccount() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, input }: { id: number | null; input: AccountInput }) =>
      (await api<{ data: Account }>(id === null ? 'POST' : 'PUT', id === null ? '/users' : `/users/${id}`, input)).data,
    onSuccess: () => void client.invalidateQueries({ queryKey: ['users'] }),
  });
}
