import { ArrowLeft, ArrowRight, Plus, Truck } from 'lucide-react';
import { useState } from 'react';
import {
  Button as AriaButton,
  Form,
  Label,
  ListBox,
  ListBoxItem,
  Popover,
  Select,
  SelectValue,
  Text,
} from 'react-aria-components';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { FormDialog } from '../components/FormDialog';
import { ReasonDialog } from '../components/ReasonDialog';
import { QuantityField } from '../components/QuantityField';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { inputClass, TextField } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe, type User } from '../lib/auth';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { dateTime } from '../lib/format';
import { findProduct, useWarehouses } from '../lib/stock';
import { usePageTitle } from '../lib/title';
import { usePlanTransfer, useTransfer, useTransferSteps, useTransfers } from '../lib/transfers';
import type { Product, Transfer, TransferLine, TransferStatus, Warehouse } from '../lib/types';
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
  const me = useMe().data;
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
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Transfers</h1>
          <p className="text-fg-muted">
            Stock moving between warehouses. The source ships it; the destination receives it.
          </p>
        </div>
        {me && can(me, 'transfers.manage') && <PlanTransfer />}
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
      {transfer.status === 'open' && can(me, 'transfers.manage') && (
        <ReasonDialog
          trigger={<Button variant="danger">Cancel transfer</Button>}
          title={`Cancel ${transfer.number}?`}
          consequence="Nothing has moved yet, so nothing is undone. It can't be shipped afterwards."
          confirm={`Cancel ${transfer.number}`}
          onConfirm={(reason) => steps.cancel.mutateAsync(reason)}
        />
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

/**
 * An admin plans a transfer: from and to (both active, different), and lines by code.
 * It reserves nothing; shipping checks what is there (D22).
 */
function PlanTransfer() {
  const navigate = useNavigate();
  const plan = usePlanTransfer();
  const warehouses = useWarehouses();
  const active = (warehouses.data ?? []).filter((w) => w.is_active);
  const [from, setFrom] = useState<number | null>(null);
  const [to, setTo] = useState<number | null>(null);
  const [code, setCode] = useState('');
  const [lines, setLines] = useState<{ product: Product; qty: number }[]>([]);
  const [notFound, setNotFound] = useState<string | null>(null);

  const addLine = async () => {
    const product = await findProduct(code);
    if (product === null || lines.some((l) => l.product.id === product.id)) {
      setNotFound(product === null ? `No single product matches ${code.trim()}.` : `${product.name} is already on it.`);
      return;
    }
    setLines((ls) => [...ls, { product, qty: 1 }]);
    setNotFound(null);
    setCode('');
  };

  return (
    <FormDialog
      trigger={
        <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
          Plan transfer
        </Button>
      }
      title="Plan a transfer"
      submit="Plan transfer"
      onOpen={() => {
        setFrom(active[0]?.id ?? null);
        setTo(active[1]?.id ?? null);
        setCode('');
        setLines([]);
        setNotFound(null);
      }}
      onSubmit={async () => {
        const t = await plan.mutateAsync({
          from_warehouse_id: from ?? 0,
          to_warehouse_id: to ?? 0,
          lines: lines.map((l) => ({ product_id: l.product.id, qty: l.qty })),
        });
        void navigate(`/transfers/${t.id}`);
      }}
    >
      {(problem) => (
        <>
          <div className="grid gap-4 sm:grid-cols-2">
            <WarehouseSelect
              label="From"
              value={from}
              onChange={setFrom}
              options={active}
              error={problem?.field('from_warehouse_id')}
            />
            <WarehouseSelect
              label="To"
              value={to}
              onChange={setTo}
              options={active}
              error={problem?.field('to_warehouse_id')}
            />
          </div>
          <div className="flex flex-wrap items-end gap-3">
            <div className="min-w-0 flex-1">
              <TextField
                label="Add a product"
                hint="Its SKU or barcode, then Add line."
                value={code}
                onChange={setCode}
                error={notFound ?? problem?.field('lines')}
              />
            </div>
            <Button onPress={() => void addLine()} isDisabled={code.trim() === ''}>
              Add line
            </Button>
          </div>
          {lines.length > 0 && (
            <ul aria-label="Lines to send" className="flex flex-col gap-3">
              {lines.map((l) => (
                <li key={l.product.id} className="flex flex-wrap items-center justify-between gap-3">
                  <span>
                    {l.product.name} <code className="font-mono text-sm text-fg-subtle">{l.product.sku}</code>
                  </span>
                  <QuantityField
                    label={`Send of ${l.product.name}`}
                    value={l.qty}
                    onChange={(qty) =>
                      setLines((ls) => ls.map((x) => (x.product.id === l.product.id ? { ...x, qty } : x)))
                    }
                  />
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </FormDialog>
  );
}

function WarehouseSelect({
  label,
  value,
  onChange,
  options,
  error,
}: {
  label: string;
  value: number | null;
  onChange: (id: number) => void;
  options: Warehouse[];
  error: string | undefined;
}) {
  const density = useDensity();
  return (
    <Select
      selectedKey={value}
      onSelectionChange={(k) => onChange(Number(k))}
      isInvalid={error !== undefined}
      className="flex flex-col gap-1"
    >
      <Label className="text-base font-medium text-fg-muted">{label}</Label>
      <AriaButton className={cn(inputClass(density), 'text-left')}>
        <SelectValue />
      </AriaButton>
      {error !== undefined && (
        <Text slot="errorMessage" className="text-sm text-danger">
          {error}
        </Text>
      )}
      <Popover className="w-(--trigger-width) rounded-md border border-border bg-surface shadow-float">
        <ListBox className="p-1 outline-none">
          {options.map((w) => (
            <ListBoxItem
              key={w.id}
              id={w.id}
              className="cursor-default rounded-sm px-3 py-2 outline-none focus:bg-surface-2 selected:bg-accent-soft selected:text-accent-text"
            >
              {w.name}
            </ListBoxItem>
          ))}
        </ListBox>
      </Popover>
    </Select>
  );
}
