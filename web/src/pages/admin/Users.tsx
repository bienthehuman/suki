import { Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Input, Label, SearchField } from 'react-aria-components';
import { useSearchParams } from 'react-router';
import { Badge } from '../../components/Badge';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { CheckboxField } from '../../components/CheckboxField';
import { CustomerPicker } from '../../components/CustomerPicker';
import { DataTable, type ColumnDef } from '../../components/DataTable';
import { EmptyState } from '../../components/EmptyState';
import { FormDialog } from '../../components/FormDialog';
import { SelectField } from '../../components/SelectField';
import { inputClass, TextField } from '../../components/TextField';
import { ApiProblem } from '../../lib/api';
import { ROLE_LABELS, useMe, type Role } from '../../lib/auth';
import { cn } from '../../lib/cn';
import { useDensity } from '../../lib/density';
import { dateTime } from '../../lib/format';
import { useWarehouses } from '../../lib/stock';
import { usePageTitle } from '../../lib/title';
import type { Account } from '../../lib/types';
import { useDebounced } from '../../lib/useDebounced';
import { useAccounts, useSaveAccount } from '../../lib/users';

const ROLES = Object.keys(ROLE_LABELS) as Role[];
const STAFF = ROLES.filter((r) => r !== 'customer');

/** Accounts, staff and buyers. Deactivated, never deleted (docs/API.md). */
export function Users() {
  usePageTitle('Users');
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const search = useDebounced(text.trim());
  const roleParam = params.get('role');
  const role = ROLES.find((r) => r === roleParam) ?? null;
  const accounts = useAccounts(search, role);
  const warehouses = useWarehouses();
  const setParam = (key: string, value: string) =>
    setParams(
      (p) => {
        if (value === '' || value === 'all') p.delete(key);
        else p.set(key, value);
        return p;
      },
      { replace: true },
    );

  const columns: ColumnDef<Account>[] = [
    {
      id: 'name',
      label: 'Name',
      isRowHeader: true,
      render: (a) => (
        <span className="flex flex-wrap items-center gap-2">
          {a.name}
          {!a.is_active && <Badge tone="neutral">Deactivated</Badge>}
        </span>
      ),
    },
    { id: 'email', label: 'Email', render: (a) => <span className="break-all">{a.email}</span> },
    {
      id: 'role',
      label: 'Role',
      render: (a) => {
        // A buyer's company, or where warehouse staff work.
        const where = a.customer_name ?? warehouses.data?.find((w) => w.id === a.warehouse_id)?.name;
        return (
          <span className="flex flex-col">
            {ROLE_LABELS[a.role]}
            {where !== undefined && <span className="text-sm text-fg-muted">{where}</span>}
          </span>
        );
      },
    },
    {
      id: 'seen',
      label: 'Last signed in',
      render: (a) =>
        a.last_login_at === null ? <span className="text-fg-muted">Never</span> : dateTime(a.last_login_at),
    },
    { id: 'edit', label: 'Change', render: (a) => <AccountDialog account={a} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Users</h1>
          <p className="text-fg-muted">Staff and buyers. Deactivating an account signs it out everywhere.</p>
        </div>
        <AccountDialog account={null} />
      </div>
      <div className="flex flex-wrap items-end gap-4">
        <SearchField
          value={text}
          onChange={(v) => {
            setText(v);
            setParam('q', v);
          }}
          className="flex w-full max-w-md flex-col gap-1"
        >
          <Label className="text-base font-medium text-fg-muted">Search</Label>
          <div className="relative">
            <Search
              aria-hidden
              className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-fg-subtle"
            />
            <Input placeholder="Name or email" className={cn(inputClass(density), 'pl-8')} />
          </div>
        </SearchField>
        <div className="w-full sm:w-56">
          <SelectField
            label="Role"
            value={role ?? 'all'}
            onChange={(r) => setParam('role', r)}
            options={[{ id: 'all', label: 'Every role' }, ...ROLES.map((r) => ({ id: r, label: ROLE_LABELS[r] }))]}
          />
        </div>
      </div>
      {accounts.isError ? (
        <Banner
          tone="danger"
          title="The users couldn't be loaded."
          action={<Button onPress={() => void accounts.refetch()}>Retry</Button>}
        >
          {accounts.error instanceof ApiProblem ? accounts.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Users"
          columns={columns}
          rows={accounts.data?.pages.flatMap((p) => p.data)}
          empty={<EmptyState title="No users match.">Try another name or email, or another role.</EmptyState>}
        />
      )}
      {accounts.hasNextPage && (
        <Button
          loading={accounts.isFetchingNextPage}
          onPress={() => void accounts.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

type Draft = {
  name: string;
  email: string;
  role: Role;
  warehouseId: number | null;
  customerId: number | null;
  password: string;
  active: boolean;
};

/** Add an account, or change one (null adds). A buyer's company is chosen once, when it's added. */
function AccountDialog({ account }: { account: Account | null }) {
  const save = useSaveAccount();
  const me = useMe().data;
  const warehouses = useWarehouses();
  const [d, setD] = useState<Draft | null>(null);
  const self = account !== null && me?.id === account.id;
  const buyer = account?.role === 'customer';
  const set =
    <K extends keyof Draft>(key: K) =>
    (value: Draft[K]) =>
      setD((x) => (x === null ? x : { ...x, [key]: value }));

  return (
    <FormDialog
      trigger={
        account === null ? (
          <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
            Add user
          </Button>
        ) : (
          <Button
            variant="ghost"
            icon={<Pencil aria-hidden className="size-4" />}
            aria-label={`Change ${account.name}`}
          >
            Change
          </Button>
        )
      }
      title={account === null ? 'Add a user' : `Change ${account.name}`}
      submit={account === null ? 'Add user' : 'Save changes'}
      onOpen={() =>
        setD({
          name: account?.name ?? '',
          email: account?.email ?? '',
          role: account?.role ?? 'sales_rep',
          warehouseId: account?.warehouse_id ?? null,
          customerId: account?.customer_id ?? null,
          password: '',
          active: account?.is_active ?? true,
        })
      }
      onSubmit={() => {
        if (d === null) return Promise.resolve();
        const common = {
          name: d.name.trim(),
          email: d.email.trim(),
          role: d.role,
          warehouse_id: d.role === 'warehouse' ? d.warehouseId : null,
        };
        return save.mutateAsync({
          id: account?.id ?? null,
          input:
            account === null
              ? { ...common, password: d.password, ...(d.role === 'customer' && { customer_id: d.customerId }) }
              : { ...common, is_active: d.active, ...(d.password !== '' && { password: d.password }) },
        });
      }}
    >
      {(problem) =>
        d === null ? null : (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField label="Name" isRequired value={d.name} onChange={set('name')} error={problem?.field('name')} />
              <TextField
                label="Email"
                type="email"
                autoComplete="off"
                isRequired
                value={d.email}
                onChange={set('email')}
                error={problem?.field('email')}
              />
            </div>
            {buyer ? (
              <p className="text-fg-muted">
                A buyer at <span className="font-medium text-fg">{account.customer_name}</span>. A buyer&apos;s account
                stays with their company.
              </p>
            ) : self ? (
              <p className="text-fg-muted">You&apos;re an admin. Another admin can change your role.</p>
            ) : (
              <SelectField
                label="Role"
                value={d.role}
                onChange={set('role')}
                options={(account === null ? ROLES : STAFF).map((r) => ({ id: r, label: ROLE_LABELS[r] }))}
                error={problem?.field('role')}
              />
            )}
            {d.role === 'warehouse' && (
              <SelectField
                label="Works in"
                value={d.warehouseId}
                onChange={set('warehouseId')}
                options={(warehouses.data ?? []).map((w) => ({ id: w.id, label: w.name }))}
                error={problem?.field('warehouse_id')}
              />
            )}
            {account === null && d.role === 'customer' && (
              <div className="flex flex-col gap-1">
                <CustomerPicker
                  label="Company"
                  placeholder="Search customers"
                  value={d.customerId}
                  onChange={set('customerId')}
                />
                {problem?.field('customer_id') !== undefined && (
                  <p className="text-sm text-danger">{problem.field('customer_id')}</p>
                )}
              </div>
            )}
            <TextField
              label={account === null ? 'Password' : 'New password'}
              type="password"
              autoComplete="new-password"
              isRequired={account === null}
              hint={
                account === null
                  ? 'At least 12 characters. Pass it on to them yourself.'
                  : 'Leave empty to keep theirs. A new one signs them out everywhere.'
              }
              value={d.password}
              onChange={set('password')}
              error={problem?.field('password')}
            />
            {account !== null && !self && (
              <CheckboxField isSelected={d.active} onChange={set('active')}>
                Can sign in
              </CheckboxField>
            )}
            {problem?.field('is_active') !== undefined && (
              <Banner tone="danger" title={problem.field('is_active') ?? ''} />
            )}
          </>
        )
      }
    </FormDialog>
  );
}
