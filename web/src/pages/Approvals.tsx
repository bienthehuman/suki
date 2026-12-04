import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { api, ApiProblem } from '../lib/api';
import { dateTime } from '../lib/format';
import { useOrders } from '../lib/orders';
import { usePageTitle } from '../lib/title';
import type { Customer, OrderSummary } from '../lib/types';

/** Why the order is waiting: over the limit, on hold, or both. Read from the customer's credit now. */
function Reason({ customerId }: { customerId: number }) {
  const customer = useQuery({
    queryKey: ['customers', 'one', customerId],
    queryFn: async () => (await api<{ data: Customer }>('GET', `/customers/${customerId}`)).data,
  });
  if (!customer.data) return <span className="text-fg-subtle">Checking…</span>;
  const c = customer.data;

  return (
    <span className="flex flex-wrap items-center gap-2">
      {c.is_on_hold && <Badge tone="warning">On hold</Badge>}
      {c.available_credit.amount < 0 && <Badge tone="danger">Over the limit</Badge>}
      {/* The API's own figure, as it formatted it: the client never does money arithmetic. */}
      <span className="text-fg-muted">
        <Money value={c.available_credit} /> available
      </span>
    </span>
  );
}

/**
 * Orders waiting for a sales manager: over the credit limit or the account on hold
 * (docs/LIFECYCLE.md). Their stock stays reserved meanwhile. The decision is made on
 * the order's own page, with the customer's credit beside it.
 */
export function Approvals() {
  usePageTitle('Approvals');
  const orders = useOrders('pending_approval', null);
  const rows = orders.data?.pages.flatMap((p) => p.data);

  const columns: ColumnDef<OrderSummary>[] = [
    {
      id: 'number',
      label: 'Order',
      isRowHeader: true,
      render: (o) => (
        <Link to={`/orders/${o.id}`} className="font-mono text-sm whitespace-nowrap">
          {o.number}
        </Link>
      ),
    },
    { id: 'customer', label: 'Customer', render: (o) => o.customer_name },
    { id: 'submitted', label: 'Submitted', render: (o) => (o.submitted_at === null ? '' : dateTime(o.submitted_at)) },
    { id: 'credit', label: 'Credit now', render: (o) => <Reason customerId={o.customer_id} /> },
    { id: 'total', label: 'Total', numeric: true, render: (o) => (o.total === null ? '' : <Money value={o.total} />) },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Approvals</h1>
        <p className="text-fg-muted">
          Orders over the credit limit or for an account on hold. Their stock stays reserved until you decide.
        </p>
      </div>
      {orders.isError ? (
        <Banner
          tone="danger"
          title="The queue couldn't be loaded."
          action={<Button onPress={() => void orders.refetch()}>Retry</Button>}
        >
          {orders.error instanceof ApiProblem ? orders.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Orders waiting for approval"
          columns={columns}
          rows={rows}
          empty={
            <EmptyState title="Nothing is waiting.">
              Orders over the credit limit, or for an account on hold, appear here.
            </EmptyState>
          }
        />
      )}
      {orders.hasNextPage && (
        <Button loading={orders.isFetchingNextPage} onPress={() => void orders.fetchNextPage()} className="self-start">
          Load more
        </Button>
      )}
    </div>
  );
}
