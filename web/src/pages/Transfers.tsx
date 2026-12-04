import { ArrowLeft, ArrowRight, Truck } from 'lucide-react';
import { useState } from 'react';
import { Form } from 'react-aria-components';
import { Link, useParams, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { QuantityField } from '../components/QuantityField';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { TextField } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe, type User } from '../lib/auth';
import { dateTime } from '../lib/format';
import { useWarehouses } from '../lib/stock';
import { usePageTitle } from '../lib/title';
import { useTransfer, useTransferSteps, useTransfers } from '../lib/transfers';
import type { Transfer, TransferLine, TransferStatus } from '../lib/types';
import { NotFound } from './NotFound';

function useWarehouseName() {
  const warehouses = useWarehouses();
  return (id: number) => warehouses.data?.find((w) => w.id === id)?.name ?? '…';
}

const FILTERS: { id: TransferStatus | 'all'; label: string }[] = [
  { id: 'all', label: 'All' },
  { id: 'open', label: 'Open' },
  { id: 'in_transit', label: 'In transit' },
  { id: 'received', label: 'Received' },
  { id: 'cancelled', label: 'Cancelled' },
];

/** Stock moving between warehouses: what leaves or arrives at the user's, or everything for an admin. */
export function Transfers() {
  usePageTitle('Transfers');
  const [params] = useSearchParams();
  const status = (params.get('status') as TransferStatus | null) ?? null;
  const transfers = useTransfers(status);
  const warehouse = useWarehouseName();

  const columns: ColumnDef<Transfer>[] = [
    {
      id: 'number',
      label: 'Transfer',
      isRowHeader: true,
      render: (t) => (
        <Link to={`/transfers/${t.id}`} className="font-mono text-sm whitespace-nowrap">
          {t.number}
        </Link>
      ),
    },
    {
      id: 'route',
      label: 'From, to',
      render: (t) => (
        <span className="inline-flex flex-wrap items-center gap-1">
          {warehouse(t.from_warehouse_id)}
          <ArrowRight aria-label="to" className="size-4 text-fg-subtle" />
          {warehouse(t.to_warehouse_id)}
        </span>
      ),
    },
    { id: 'status', label: 'Status', render: (t) => <StatusBadge subject="transfer" status={t.status} /> },
    { id: 'created', label: 'Planned', render: (t) => dateTime(t.created_at) },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Transfers</h1>
        <p className="text-fg-muted">
          Stock moving between warehouses. The source ships it; the destination receives it.
        </p>
      </div>
      <nav aria-label="Status" className="flex flex-wrap gap-2">
        {FILTERS.map((f) => {
          const current = (status ?? 'all') === f.id;
          return (
            <Link
              key={f.id}
              to={f.id === 'all' ? '/transfers' : `/transfers?status=${f.id}`}
              aria-current={current ? 'page' : undefined}
              className={
                current
                  ? 'rounded-full bg-accent-soft px-3 py-1 font-medium text-accent-text no-underline'
                  : 'rounded-full px-3 py-1 text-fg-muted no-underline hover:bg-surface-2 hover:text-fg'
              }
            >
              {f.label}
            </Link>
          );
        })}
      </nav>
      {transfers.isError ? (
        <Banner
          tone="danger"
          title="The transfers couldn't be loaded."
          action={<Button onPress={() => void transfers.refetch()}>Retry</Button>}
        >
          {transfers.error instanceof ApiProblem ? transfers.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Transfers"
          columns={columns}
          rows={transfers.data?.pages.flatMap((p) => p.data)}
          empty={
            <EmptyState
              title="No transfers here."
              action={status === null ? undefined : <Link to="/transfers">Show them all</Link>}
            >
              Transfers leaving or arriving at your warehouse appear here.
            </EmptyState>
          }
        />
      )}
      {transfers.hasNextPage && (
        <Button
          loading={transfers.isFetchingNextPage}
          onPress={() => void transfers.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

/** One transfer: its lines, and Ship or Receive for the warehouse whose turn it is. */
export function TransferDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const transfer = useTransfer(id);
  const warehouse = useWarehouseName();
  usePageTitle(transfer.data?.number ?? 'Transfer');

  if (transfer.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-48" />
        <Skeleton className="h-24 w-full" />
      </div>
    );
  }
  if (transfer.isError) {
    if (transfer.error instanceof ApiProblem && transfer.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The transfer couldn't be loaded."
        action={<Button onPress={() => void transfer.refetch()}>Retry</Button>}
      >
        {transfer.error instanceof ApiProblem ? transfer.error.detail : ''}
      </Banner>
    );
  }

  const t = transfer.data;
  const lines = t.lines ?? [];
  const facts: [string, string | null][] = [
    ['From', warehouse(t.from_warehouse_id)],
    ['To', warehouse(t.to_warehouse_id)],
    ['Planned', dateTime(t.created_at)],
    ['Shipped', t.shipped_at === null ? null : dateTime(t.shipped_at)],
    ['Received', t.received_at === null ? null : dateTime(t.received_at)],
    ['Cancelled', t.cancelled_at === null ? null : dateTime(t.cancelled_at)],
  ];
  const columns: ColumnDef<TransferLine & { id: number }>[] = [
    { id: 'sku', label: 'SKU', render: (l) => <code className="font-mono text-sm whitespace-nowrap">{l.sku}</code> },
    { id: 'name', label: 'Product', isRowHeader: true, render: (l) => l.name },
    { id: 'qty', label: 'Sent', numeric: true, render: (l) => l.qty },
    { id: 'received', label: 'Arrived', numeric: true, render: (l) => (l.qty_received === null ? '' : l.qty_received) },
    { id: 'lost', label: 'Lost', render: (l) => (l.lost > 0 ? `${l.lost}: ${l.lost_reason ?? ''}` : '') },
  ];

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-5">
      <Link to="/transfers" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Transfers
      </Link>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="font-mono text-xl font-semibold">
          <span className="sr-only">Transfer </span>
          {t.number}
        </h1>
        <StatusBadge subject="transfer" status={t.status} />
      </div>
      {t.status === 'cancelled' && t.reason !== null && (
        <Banner tone="info" title="Cancelled.">
          {t.reason}
        </Banner>
      )}
      <dl className="grid max-w-xl grid-cols-3 gap-x-4 gap-y-2">
        {facts
          .filter(([, v]) => v !== null)
          .map(([label, value]) => (
            <div key={label} className="contents">
              <dt className="text-fg-muted">{label}</dt>
              <dd className="col-span-2">{value}</dd>
            </div>
          ))}
      </dl>
      {me && <Steps transfer={t} me={me} />}
      <section aria-labelledby="lines-heading" className="flex flex-col gap-3">
        <h2 id="lines-heading" className="text-lg font-semibold">
          Lines
        </h2>
        <DataTable
          label="Transfer lines"
          columns={columns}
          rows={lines.map((l) => ({ ...l, id: l.product_id }))}
          empty={null}
        />
      </section>
    </div>
  );
}

/**
 * The source's staff ship an open transfer; the destination's receive one in transit,
 * saying what arrived. A shortfall needs a reason and is recorded as lost (D24).
 */
function Steps({ transfer, me }: { transfer: Transfer; me: User }) {
  const steps = useTransferSteps(transfer.id);
  const lines = transfer.lines ?? [];
  const [arrived, setArrived] = useState<Record<number, number>>(() =>
    Object.fromEntries(lines.map((l) => [l.product_id, l.qty])),
  );
  const [reasons, setReasons] = useState<Record<number, string>>({});
  const problem = [steps.ship.error, steps.receive.error].find((e) => e instanceof ApiProblem) as
    ApiProblem | undefined;
  const mayShip =
    transfer.status === 'open' && can(me, 'transfers.ship') && me.warehouse_id === transfer.from_warehouse_id;
  const mayReceive =
    transfer.status === 'in_transit' && can(me, 'stock.receive') && me.warehouse_id === transfer.to_warehouse_id;
  const short = lines.filter((l) => (arrived[l.product_id] ?? l.qty) < l.qty);
  const missingReason = short.some((l) => (reasons[l.product_id] ?? '').trim() === '');

  return (
    <>
      {problem !== undefined && (
        <Banner
          tone="danger"
          title={
            problem.slug === 'insufficient-stock' ? 'Orders have taken some of this stock.' : "That didn't go through."
          }
        >
          {problem.detail}
        </Banner>
      )}
      {mayShip && (
        <Button
          variant="primary"
          icon={<Truck aria-hidden className="size-5" />}
          loading={steps.ship.isPending}
          onPress={() => steps.ship.mutate()}
          className="self-start"
        >
          Ship {transfer.number}
        </Button>
      )}
      {mayReceive && (
        <Form
          onSubmit={(e) => {
            e.preventDefault();
            steps.receive.mutate(
              lines.map((l) => {
                const qty = arrived[l.product_id] ?? l.qty;
                return {
                  product_id: l.product_id,
                  qty,
                  ...(qty < l.qty ? { reason: (reasons[l.product_id] ?? '').trim() } : {}),
                };
              }),
            );
          }}
          className="flex flex-col gap-4 rounded-md border border-border bg-surface p-4"
        >
          <h2 className="text-lg font-semibold">Receive</h2>
          <p className="text-fg-muted">
            Say how many of each arrived. Anything short needs a reason, and is recorded as lost.
          </p>
          <ul aria-label="What arrived" className="flex flex-col gap-4">
            {lines.map((l) => {
              const qty = arrived[l.product_id] ?? l.qty;
              return (
                <li key={l.product_id} className="flex flex-col gap-2">
                  <p className="font-medium">
                    {l.name} <span className="text-fg-muted">({l.qty} sent)</span>
                  </p>
                  <QuantityField
                    label={`Arrived of ${l.name}`}
                    value={qty}
                    min={0}
                    onChange={(n) => setArrived((a) => ({ ...a, [l.product_id]: Math.min(n, l.qty) }))}
                  />
                  {qty < l.qty && (
                    <TextField
                      label={`Why ${l.qty - qty} didn't arrive`}
                      isRequired
                      maxLength={255}
                      value={reasons[l.product_id] ?? ''}
                      onChange={(v) => setReasons((r) => ({ ...r, [l.product_id]: v }))}
                    />
                  )}
                </li>
              );
            })}
          </ul>
          <Button
            type="submit"
            variant="primary"
            loading={steps.receive.isPending}
            isDisabled={missingReason}
            className="self-start"
          >
            Receive {transfer.number}
          </Button>
        </Form>
      )}
      {transfer.status === 'received' && (
        <Banner tone="success" title={`${transfer.number} was received.`}>
          {lines.some((l) => l.lost > 0)
            ? 'What did not arrive is recorded as lost.'
            : 'Everything that was sent arrived.'}
        </Banner>
      )}
    </>
  );
}
