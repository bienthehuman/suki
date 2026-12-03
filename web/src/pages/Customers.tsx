import { ArrowLeft, Search } from 'lucide-react';
import { useState } from 'react';
import { Checkbox, Input, Label, SearchField } from 'react-aria-components';
import { Link, useParams, useSearchParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { CreditSummary } from '../components/CreditSummary';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { ReasonDialog } from '../components/ReasonDialog';
import { Skeleton } from '../components/Skeleton';
import { inputClass } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { cn } from '../lib/cn';
import { useCustomer, useCustomers, useHold } from '../lib/customers';
import { useDensity } from '../lib/density';
import { usePageTitle } from '../lib/title';
import type { Customer } from '../lib/types';
import { useDebounced } from '../lib/useDebounced';
import { NotFound } from './NotFound';

/** The customers the user may see, with their credit as it stands now. */
export function Customers() {
  usePageTitle('Customers');
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const search = useDebounced(text.trim());
  const onHold = params.get('on_hold') === '1';
  const customers = useCustomers(search, onHold);

  const columns: ColumnDef<Customer>[] = [
    { id: 'code', label: 'Code', render: (c) => <code className="font-mono text-sm whitespace-nowrap">{c.code}</code> },
    {
      id: 'name',
      label: 'Customer',
      isRowHeader: true,
      render: (c) => (
        <span className="flex flex-wrap items-center gap-2">
          <Link to={`/customers/${c.id}`}>{c.name}</Link>
          {c.is_on_hold && <Badge tone="warning">On hold</Badge>}
          {!c.is_active && <Badge tone="neutral">Inactive</Badge>}
        </span>
      ),
    },
    { id: 'limit', label: 'Credit limit', numeric: true, render: (c) => <Money value={c.credit_limit} /> },
    { id: 'exposure', label: 'Open', numeric: true, render: (c) => <Money value={c.exposure} /> },
    {
      id: 'available',
      label: 'Available',
      numeric: true,
      render: (c) =>
        c.available_credit.amount < 0 ? (
          <span className="inline-flex items-center gap-2">
            <Badge tone="danger">Over</Badge>
            <Money value={c.available_credit} className="text-danger" />
          </span>
        ) : (
          <Money value={c.available_credit} />
        ),
    },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Customers</h1>
        <p className="text-fg-muted">Credit as it stands now: the limit, what is open against it, and what is left.</p>
      </div>
      <div className="flex flex-wrap items-end gap-4">
        <SearchField
          value={text}
          onChange={(v) => {
            setText(v);
            setParams(
              (p) => {
                if (v === '') p.delete('q');
                else p.set('q', v);
                return p;
              },
              { replace: true },
            );
          }}
          className="flex w-full max-w-md flex-col gap-1"
        >
          <Label className="text-base font-medium text-fg-muted">Search</Label>
          <div className="relative">
            <Search
              aria-hidden
              className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-fg-subtle"
            />
            <Input placeholder="Name or code" className={cn(inputClass(density), 'pl-8')} />
          </div>
        </SearchField>
        <Checkbox
          isSelected={onHold}
          onChange={(on) =>
            setParams((p) => {
              if (on) p.set('on_hold', '1');
              else p.delete('on_hold');
              return p;
            })
          }
          className="group flex h-8 items-center gap-2"
        >
          <span
            aria-hidden
            className="flex size-4 items-center justify-center rounded-sm border border-border-strong bg-surface group-selected:border-accent group-selected:bg-accent"
          >
            <span className="hidden size-2 rounded-sm bg-on-accent group-selected:block" />
          </span>
          On hold only
        </Checkbox>
      </div>
      {customers.isError ? (
        <Banner
          tone="danger"
          title="The customers couldn't be loaded."
          action={<Button onPress={() => void customers.refetch()}>Retry</Button>}
        >
          {customers.error instanceof ApiProblem ? customers.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Customers"
          columns={columns}
          rows={customers.data?.pages.flatMap((p) => p.data)}
          empty={
            <EmptyState title="No customers match.">
              {onHold ? 'No account is on hold.' : 'Try another name or code.'}
            </EmptyState>
          }
        />
      )}
      {customers.hasNextPage && (
        <Button
          loading={customers.isFetchingNextPage}
          onPress={() => void customers.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

/** One customer: their credit, and the hold a sales manager or admin can put on or release. */
export function CustomerDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const customer = useCustomer(id);
  const hold = useHold(id, 'hold');
  const release = useHold(id, 'release-hold');
  usePageTitle(customer.data?.name ?? 'Customer');

  if (customer.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-64" />
        <Skeleton className="w-full max-w-md" />
      </div>
    );
  }
  if (customer.isError) {
    if (customer.error instanceof ApiProblem && customer.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The customer couldn't be loaded."
        action={<Button onPress={() => void customer.refetch()}>Retry</Button>}
      >
        {customer.error instanceof ApiProblem ? customer.error.detail : ''}
      </Banner>
    );
  }

  const c = customer.data;
  const mayHold = me !== null && me !== undefined && can(me, 'customers.hold');

  return (
    <div className="flex flex-col gap-6">
      <Link to="/customers" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        All customers
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">{c.name}</h1>
          <code className="font-mono text-sm text-fg-subtle">{c.code}</code>
        </div>
        {mayHold &&
          (c.is_on_hold ? (
            <ReasonDialog
              trigger={<Button>Release hold</Button>}
              title={`Release the hold on ${c.name}?`}
              consequence="Their next orders are approved automatically again, as long as they are within the credit limit."
              confirm="Release hold"
              tone="primary"
              onConfirm={(reason) => release.mutateAsync(reason)}
            />
          ) : (
            <ReasonDialog
              trigger={<Button variant="danger">Put on hold</Button>}
              title={`Put ${c.name} on hold?`}
              consequence="Their next orders wait for a sales manager, whatever their credit. Orders already approved carry on."
              confirm="Put on hold"
              onConfirm={(reason) => hold.mutateAsync(reason)}
            />
          ))}
      </div>
      {c.is_on_hold && (
        <Banner tone="warning" title="On hold.">
          {c.hold_reason ?? 'New orders wait for a sales manager.'}
        </Banner>
      )}
      <section aria-labelledby="credit-heading" className="flex flex-col gap-3">
        <h2 id="credit-heading" className="text-lg font-semibold">
          Credit
        </h2>
        <CreditSummary customer={c} />
        <p className="text-sm text-fg-muted">Payment terms: {c.payment_terms_days} days.</p>
      </section>
      <Link to={`/orders?customer=${c.id}`}>See their orders</Link>
    </div>
  );
}
