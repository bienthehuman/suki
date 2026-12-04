import { useQuery } from '@tanstack/react-query';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { usePriceLists } from '../lib/admin';
import { api } from '../lib/api';
import { useSaveCustomer } from '../lib/customers';
import { parsePesos, pesosText } from '../lib/money';
import { useWarehouses } from '../lib/stock';
import type { Account, Customer, Page } from '../lib/types';
import { Banner } from './Banner';
import { Button } from './Button';
import { CheckboxField } from './CheckboxField';
import { FormDialog } from './FormDialog';
import { SelectField } from './SelectField';
import { TextField } from './TextField';

/** The active sales reps an admin can give a customer to. */
export function useReps() {
  return useQuery({
    queryKey: ['users', 'reps'],
    queryFn: async () => (await api<Page<Account>>('GET', '/users?role=sales_rep&is_active=1&limit=100')).data,
  });
}

type Draft = {
  code: string;
  name: string;
  limit: string;
  terms: string;
  rep: number;
  priceList: number;
  warehouse: number;
  active: boolean;
};

// 0 stands for "none" in the selects: no rep, base prices, the first active warehouse.
const draftOf = (c: Customer | null): Draft => ({
  code: c?.code ?? '',
  name: c?.name ?? '',
  limit: c ? pesosText(c.credit_limit.amount) : '',
  terms: String(c?.payment_terms_days ?? 30),
  rep: c?.sales_rep_id ?? 0,
  priceList: c?.price_list_id ?? 0,
  warehouse: c?.warehouse_id ?? 0,
  active: c?.is_active ?? true,
});

/**
 * Add a customer (null) or change one. Admins only. A new customer opens on its own
 * page; their buyers' accounts are added on the users screen.
 */
export function CustomerDialog({ customer }: { customer: Customer | null }) {
  const save = useSaveCustomer();
  const navigate = useNavigate();
  const reps = useReps();
  const lists = usePriceLists();
  const warehouses = useWarehouses();
  const [d, setD] = useState<Draft>(() => draftOf(customer));
  const set =
    <K extends keyof Draft>(key: K) =>
    (value: Draft[K]) =>
      setD((x) => ({ ...x, [key]: value }));
  const limit = parsePesos(d.limit);
  const terms = /^\d{1,3}$/.test(d.terms.trim()) ? Number(d.terms) : null;
  const none = (id: number) => (id === 0 ? null : id);
  // A rep or list that has since been deactivated stays choosable while it's still theirs.
  const repOptions = (reps.data ?? []).map((r) => ({ id: r.id, label: r.name }));
  if (customer?.sales_rep_id != null && !repOptions.some((r) => r.id === customer.sales_rep_id)) {
    repOptions.push({ id: customer.sales_rep_id, label: 'Their rep (no longer active)' });
  }
  const listOptions = (lists.data ?? [])
    .filter((l) => l.is_active || l.id === customer?.price_list_id)
    .map((l) => ({ id: l.id, label: l.is_active ? l.name : `${l.name} (inactive)` }));

  return (
    <FormDialog
      trigger={
        customer === null ? (
          <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
            Add customer
          </Button>
        ) : (
          <Button icon={<Pencil aria-hidden className="size-4" />}>Change details</Button>
        )
      }
      title={customer === null ? 'Add a customer' : `Change ${customer.name}`}
      submit={customer === null ? 'Add customer' : 'Save changes'}
      onOpen={() => setD(draftOf(customer))}
      onSubmit={async () => {
        const saved = await save.mutateAsync({
          id: customer?.id ?? null,
          input: {
            code: d.code.trim(),
            name: d.name.trim(),
            // Invalid entries are sent as -1, so the API's own 422 explains them.
            credit_limit: limit ?? -1,
            payment_terms_days: terms ?? -1,
            sales_rep_id: none(d.rep),
            price_list_id: none(d.priceList),
            warehouse_id: none(d.warehouse),
            ...(customer === null ? {} : { is_active: d.active }),
          },
        });
        if (customer === null) void navigate(`/customers/${saved.id}`);
      }}
    >
      {(problem) => (
        <>
          <div className="grid gap-4 sm:grid-cols-3">
            <TextField
              label="Code"
              hint="Letters, digits, dashes."
              isRequired
              value={d.code}
              onChange={set('code')}
              error={problem?.field('code')}
            />
            <div className="sm:col-span-2">
              <TextField label="Name" isRequired value={d.name} onChange={set('name')} error={problem?.field('name')} />
            </div>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField
              label="Credit limit (₱)"
              inputMode="decimal"
              isRequired
              value={d.limit}
              onChange={set('limit')}
              error={d.limit !== '' && limit === null ? 'Pesos, like 50,000.' : problem?.field('credit_limit')}
            />
            <TextField
              label="Payment terms (days)"
              inputMode="numeric"
              isRequired
              value={d.terms}
              onChange={set('terms')}
              error={terms === null ? 'Whole days, 0 to 365.' : problem?.field('payment_terms_days')}
            />
          </div>
          <SelectField
            label="Sales rep"
            value={d.rep}
            onChange={set('rep')}
            options={[{ id: 0, label: 'No rep' }, ...repOptions]}
            error={problem?.field('sales_rep_id')}
          />
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField
              label="Price list"
              value={d.priceList}
              onChange={set('priceList')}
              options={[{ id: 0, label: 'Base prices' }, ...listOptions]}
              error={problem?.field('price_list_id')}
            />
            <SelectField
              label="Home warehouse"
              value={d.warehouse}
              onChange={set('warehouse')}
              options={[
                { id: 0, label: 'The first active one' },
                ...(warehouses.data ?? []).map((w) => ({ id: w.id, label: w.name })),
              ]}
              error={problem?.field('warehouse_id')}
            />
          </div>
          {customer !== null && (
            <>
              <CheckboxField isSelected={d.active} onChange={set('active')}>
                Active
              </CheckboxField>
              {customer.is_active && !d.active && (
                <Banner tone="warning" title="Their buyers are signed out and can't sign in.">
                  Orders already submitted carry on.
                </Banner>
              )}
            </>
          )}
        </>
      )}
    </FormDialog>
  );
}
