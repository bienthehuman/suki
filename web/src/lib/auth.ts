import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, ApiProblem, csrfCookie } from './api';

export type Role = 'admin' | 'sales_manager' | 'sales_rep' | 'warehouse' | 'customer';

/** GET /me (docs/API.md). Permissions decide what the UI offers; the API still checks everything. */
export type User = {
  id: number;
  name: string;
  email: string;
  role: Role;
  customer_id: number | null;
  /** Warehouse staff's own warehouse; null for everyone else. */
  warehouse_id: number | null;
  permissions: string[];
};

export const ROLE_LABELS: Record<Role, string> = {
  admin: 'Admin',
  sales_manager: 'Sales manager',
  sales_rep: 'Sales rep',
  warehouse: 'Warehouse',
  customer: 'Customer',
};

const ME = ['me'] as const;

/** The signed-in user, or null when there is no session. */
export function useMe() {
  return useQuery({
    queryKey: ME,
    queryFn: async (): Promise<User | null> => {
      try {
        return (await api<{ data: User }>('GET', '/me')).data;
      } catch (e) {
        if (e instanceof ApiProblem && e.status === 401) return null;
        throw e;
      }
    },
    staleTime: 5 * 60_000,
  });
}

export function useSignIn() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (credentials: { email: string; password: string }) => {
      await csrfCookie();
      return (await api<{ data: User }>('POST', '/auth/login', credentials)).data;
    },
    onSuccess: (user) => {
      client.clear(); // nothing cached for a previous user survives
      client.setQueryData(ME, user);
    },
  });
}

export function useSignOut() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: () => api<undefined>('POST', '/auth/logout'),
    onSettled: () => {
      client.clear();
      client.setQueryData(ME, null);
    },
  });
}

export function can(user: User, permission: string): boolean {
  return user.permissions.includes(permission);
}
