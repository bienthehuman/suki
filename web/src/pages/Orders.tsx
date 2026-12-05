import { ArrowLeft, ChevronDown, FileText } from 'lucide-react';
import { Label, ListBox, ListBoxItem, Popover, Select, SelectValue, Button as AriaButton } from 'react-aria-components';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { CreditSummary } from '../components/CreditSummary';
import { CustomerPicker } from '../components/CustomerPicker';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { OrderHistory } from '../components/OrderHistory';
import { ReasonDialog } from '../components/ReasonDialog';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { inputClass } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { dateTime } from '../lib/format';
import { useCustomer } from '../lib/customers';
import { useInvoiceOrder } from '../lib/invoices';
import { canCancel, ORDER_STATUSES, useCancelOrder, useDecision, useOrder, useOrders } from '../lib/orders';
import { statusLabel } from '../lib/status';
import { usePageTitle } from '../lib/title';
import type { OrderLine, OrderStatus, OrderSummary } from '../lib/types';
import { NotFound } from './NotFound';

/** Every order the user may see, newest first, filtered by status and (for staff) customer. */
export function Orders() {
  usePageTitle('Orders');
  const me = useMe().data;
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const status = (params.get('status') as OrderStatus | null) ?? null;
  const picked = params.get('customer');
  const customerId = picked === null ? null : Number(picked);
  const staff = me?.role !== 'customer';
  const orders = useOrders(status, customerId);
  const set = (key: string, value: string | null) =>
    setParams((p) => {
      if (value === null) p.delete(key);
      else p.set(key, value);
      return p;
    });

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
    ...(staff ? [{ id: 'customer', label: 'Customer', render: (o: OrderSummary) => o.customer_name }] : []),
    { id: 'status', label: 'Status', render: (o) => <StatusBadge subject="order" status={o.status} /> },
    {
      id: 'submitted',
      label: 'Submitted',
      render: (o) =>
        o.submitted_at === null ? <span className="text-fg-subtle">Not yet</span> : dateTime(o.submitted_at),
    },
    { id: 'total', label: 'Total', numeric: true, render: (o) => (o.total === null ? '' : <Money value={o.total} />) },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Orders</h1>
        <p className="text-fg-muted">Newest first. Totals appear once an order is submitted.</p>
      </div>

      <div className="flex flex-wrap items-end gap-4">
        <Select
          selectedKey={status ?? 'all'}
          onSelectionChange={(key) => set('status', key === 'all' ? null : String(key))}
          className="flex w-56 flex-col gap-1"
        >
          <Label className="text-base font-medium text-fg-muted">Status</Label>
          <AriaButton className={cn(inputClass(density), 'flex items-center justify-between text-left')}>
            <SelectValue />
            <ChevronDown aria-hidden className="size-4 text-fg-subtle" />
          </AriaButton>
          <Popover className="w-(--trigger-width) rounded-md border border-border bg-surface shadow-float">
            <ListBox className="max-h-80 overflow-auto p-1 outline-none">
              {['all', ...ORDER_STATUSES].map((s) => (
                <ListBoxItem
                  key={s}
                  id={s}
                  className="cursor-default rounded-sm px-3 py-2 outline-none focus:bg-surface-2 selected:bg-accent-soft selected:text-accent-text"
                >
                  {s === 'all' ? 'All statuses' : statusLabel(s)}
                </ListBoxItem>
              ))}
            </ListBox>
          </Popover>
        </Select>
        {staff && (
          <CustomerPicker
            label="Customer"
            value={customerId}
            onChange={(id) => set('customer', id === null ? null : String(id))}
          />
        )}
      </div>

      {orders.isError ? (
        <Banner
          tone="danger"
          title="The orders couldn't be loaded."
          action={<Button onPress={() => void orders.refetch()}>Retry</Button>}
        >
          {orders.error instanceof ApiProblem ? orders.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Orders"
          columns={columns}
          rows={orders.data?.pages.flatMap((p) => p.data)}
          empty={
            status === null && customerId === null ? (
              <EmptyState
                title="No orders yet."
                action={
                  me !== undefined && me !== null && can(me, 'orders.create') ? (
                    <Link to="/catalog">Browse the catalog</Link>
                  ) : undefined
                }
              >
                Orders appear here, newest first, as soon as they are started.
              </EmptyState>
            ) : (
              <EmptyState title="No orders match." action={<Link to="/orders">Clear the filters</Link>}>
                Try another status{staff ? ' or customer' : ''}.
              </EmptyState>
            )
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

/** One order: where it stands, what is on it, and Cancel when the user may. */
export function OrderDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const order = useOrder(id);
  const cancel = useCancelOrder(id);
  usePageTitle(order.data?.number ?? 'Order');

  if (order.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-48" />
        <Skeleton className="w-full max-w-2xl" />
        <Skeleton className="w-full max-w-2xl" />
      </div>
    );
  }
  if (order.isError) {
    // Missing and not-yours answer the same (docs/RBAC.md).
    if (order.error instanceof ApiProblem && order.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The order couldn't be loaded."
        action={<Button onPress={() => void order.refetch()}>Retry</Button>}
      >
        {order.error instanceof ApiProblem ? order.error.detail : ''}
      </Banner>
    );
  }

  const o = order.data;
  const lineColumns: ColumnDef<OrderLine & { id: number }>[] = [
    { id: 'sku', label: 'SKU', render: (l) => <code className="font-mono text-sm whitespace-nowrap">{l.sku}</code> },
    { id: 'name', label: 'Product', isRowHeader: true, render: (l) => l.name },
    { id: 'qty', label: 'Qty', numeric: true, render: (l) => `${l.qty} ${l.unit}` },
    {
      id: 'price',
      label: 'Unit price',
      numeric: true,
      render: (l) => (l.unit_price === null ? '' : <Money value={l.unit_price} />),
    },
    {
      id: 'total',
      label: 'Line total',
      numeric: true,
      render: (l) => (l.line_total === null ? '' : <Money value={l.line_total} />),
    },
  ];
  const facts: [string, string | null][] = [
    ['Customer', o.customer_name],
    ['Submitted', o.submitted_at === null ? null : dateTime(o.submitted_at)],
    ['Approved', o.approved_at === null ? null : dateTime(o.approved_at)],
    ['Shipped', o.shipped_at === null ? null : dateTime(o.shipped_at)],
    ['Cancelled', o.cancelled_at === null ? null : dateTime(o.cancelled_at)],
  ];
  const cartHref = me?.role === 'customer' ? '/catalog' : `/catalog?customer=${o.customer_id}`;

  return (
    <div className="flex flex-col gap-6">
      <Link to="/orders" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        All orders
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="font-mono text-xl font-semibold">
            <span className="sr-only">Order </span>
            {o.number}
          </h1>
          <StatusBadge subject="order" status={o.status} />
        </div>
        <div className="flex flex-wrap gap-3">
          {me && o.status === 'shipped' && can(me, 'orders.invoice') && <InvoiceButton orderId={o.id} />}
          {o.invoice !== null && me && can(me, 'invoices.view') && (
            <Link to={`/invoices/${o.invoice.id}`} className="inline-flex items-center gap-1 self-center">
              <FileText aria-hidden className="size-4" />
              Invoice {o.invoice.number}
            </Link>
          )}
          {me && o.status === 'pending_approval' && can(me, 'orders.approve') && (
            <Decision orderId={o.id} number={o.number} />
          )}
          {me && canCancel(me, o.status) && (
            <ReasonDialog
              trigger={<Button variant="danger">Cancel order</Button>}
              title={`Cancel order ${o.number}?`}
              consequence={
                o.status === 'draft'
                  ? 'The draft is closed. Nothing is reserved yet.'
                  : 'Its reserved stock is released, and any pick list is voided. This cannot be undone.'
              }
              confirm={`Cancel order ${o.number}`}
              onConfirm={(reason) => cancel.mutateAsync(reason)}
            />
          )}
        </div>
      </div>

      {o.status === 'pending_approval' && (
        <Banner tone="warning" title="Waiting for a sales manager.">
          It is over the credit limit or the account is on hold. The stock is reserved meanwhile.
        </Banner>
      )}
      {o.status === 'pending_approval' && me && can(me, 'orders.approve') && (
        <CustomerCredit customerId={o.customer_id} />
      )}
      {o.status === 'draft' && (
        <Banner
          tone="info"
          title="This order is still a draft."
          action={<Link to={cartHref}>Open it in the catalog</Link>}
        >
          Prices are fixed when it is submitted.
        </Banner>
      )}
      {(o.rejection_reason ?? o.cancellation_reason) !== null && (
        <Banner
          tone={o.status === 'rejected' ? 'danger' : 'info'}
          title={o.status === 'rejected' ? 'Rejected.' : 'Cancelled.'}
        >
          {o.rejection_reason ?? o.cancellation_reason}
        </Banner>
      )}

      <dl className="grid max-w-xl grid-cols-3 gap-x-4 gap-y-2">
        {facts
          .filter(([, value]) => value !== null)
          .map(([label, value]) => (
            <div key={label} className="contents">
              <dt className="text-fg-muted">{label}</dt>
              <dd className="col-span-2">{value}</dd>
            </div>
          ))}
      </dl>

      <section aria-labelledby="lines-heading" className="flex flex-col gap-3">
        <h2 id="lines-heading" className="text-lg font-semibold">
          Lines
        </h2>
        <DataTable
          label="Order lines"
          columns={lineColumns}
          rows={o.lines.map((l) => ({ ...l, id: l.product_id }))}
          empty={<EmptyState title="No lines." />}
        />
        {o.total !== null && (
          <div className="flex justify-end gap-6 text-lg">
            <span className="text-fg-muted">Total</span>
            <Money value={o.total} className="font-semibold" />
          </div>
        )}
      </section>

      <OrderHistory orderId={o.id} />
    </div>
  );
}

/**
 * Approve or reject (a sales manager's call). Approving doesn't re-run the credit check:
 * sending the order here was the check, and the manager has the figures (docs/LIFECYCLE.md).
 */
function Decision({ orderId, number }: { orderId: number; number: string }) {
  const { approve, reject } = useDecision(orderId);
  const problem = approve.error instanceof ApiProblem ? approve.error : null;

  return (
    <>
      <Button variant="primary" loading={approve.isPending} onPress={() => approve.mutate()}>
        Approve
      </Button>
      <ReasonDialog
        trigger={<Button variant="danger">Reject</Button>}
        title={`Reject order ${number}?`}
        consequence="Its reserved stock is released, and the buyer sees your reason. This cannot be undone."
        confirm={`Reject order ${number}`}
        onConfirm={(reason) => reject.mutateAsync(reason)}
      />
      {problem !== null && (
        <div className="w-full">
          <Banner tone="danger" title="It couldn't be approved.">
            {problem.detail}
          </Banner>
        </div>
      )}
    </>
  );
}

/** The customer's credit now, beside a decision that depends on it. */
function CustomerCredit({ customerId }: { customerId: number }) {
  const customer = useCustomer(customerId);

  return (
    <section
      aria-labelledby="credit-heading"
      className="flex flex-col gap-3 rounded-md border border-border bg-surface p-4"
    >
      <h2 id="credit-heading" className="text-lg font-semibold">
        Customer credit now
      </h2>
      {customer.data ? (
        <>
          <CreditSummary customer={customer.data} />
          <Link to={`/customers/${customerId}`} className="self-start">
            Open the customer
          </Link>
        </>
      ) : customer.isError ? (
        <p className="text-danger-text">
          {customer.error instanceof ApiProblem ? customer.error.detail : 'Not available.'}
        </p>
      ) : (
        <Skeleton className="w-full max-w-md" />
      )}
    </section>
  );
}

/** Invoice a shipped order, then open the new invoice. */
function InvoiceButton({ orderId }: { orderId: number }) {
  const invoice = useInvoiceOrder(orderId);
  const navigate = useNavigate();
  return (
    <div className="flex flex-col items-end gap-2">
      <Button
        variant="primary"
        loading={invoice.isPending}
        onPress={() => invoice.mutate(undefined, { onSuccess: (i) => void navigate(`/invoices/${i.id}`) })}
      >
        Invoice order
      </Button>
      {invoice.error instanceof ApiProblem && <p className="text-sm text-danger">{invoice.error.detail}</p>}
    </div>
  );
}
