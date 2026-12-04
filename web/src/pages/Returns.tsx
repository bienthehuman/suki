import { ArrowLeft, PackagePlus } from 'lucide-react';
import { useState } from 'react';
import { Form } from 'react-aria-components';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { QuantityField } from '../components/QuantityField';
import { ReasonDialog } from '../components/ReasonDialog';
import { SelectField } from '../components/SelectField';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { TextField } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { date, dateTime } from '../lib/format';
import { useRecordReturn, useReturn, useReturnable, useReturns, useReturnSteps } from '../lib/returns';
import { statusLabel } from '../lib/status';
import { usePageTitle } from '../lib/title';
import type { OrderReturn, Returnable, ReturnStatus } from '../lib/types';
import { NotFound } from './NotFound';

const STATUSES: ReturnStatus[] = ['pending', 'approved', 'rejected'];

const units = (qty: number, unit: string) => `${qty} ${unit}${qty === 1 ? '' : 's'}`;

/** Returns the user may see, newest first: the sales manager's queue, or what the warehouse recorded. */
export function Returns() {
  usePageTitle('Returns');
  const me = useMe().data;
  const [params, setParams] = useSearchParams();
  const status = STATUSES.find((s) => s === params.get('status')) ?? null;
  const returns = useReturns(status);
  const mayRecord = me !== undefined && me !== null && can(me, 'returns.record');

  const columns: ColumnDef<OrderReturn>[] = [
    {
      id: 'number',
      label: 'Return',
      isRowHeader: true,
      render: (r) => (
        <Link to={`/returns/${r.id}`} className="font-mono text-sm whitespace-nowrap">
          {r.number}
        </Link>
      ),
    },
    { id: 'order', label: 'Order', render: (r) => <span className="font-mono text-sm">{r.order_number}</span> },
    { id: 'customer', label: 'Customer', render: (r) => r.customer_name },
    { id: 'status', label: 'Status', render: (r) => <StatusBadge subject="return" status={r.status} /> },
    { id: 'recorded', label: 'Recorded', render: (r) => date(r.created_at) },
    { id: 'reason', label: 'Reason', render: (r) => r.reason },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Returns</h1>
          <p className="text-fg-muted">
            Goods that came back from shipped orders. They go back on the shelf once a sales manager approves.
          </p>
        </div>
        {mayRecord && (
          <Link to="/returns/new" className="inline-flex items-center gap-2">
            <PackagePlus aria-hidden className="size-5" />
            Record a return
          </Link>
        )}
      </div>
      <div className="w-full sm:w-56">
        <SelectField
          label="Status"
          value={status ?? 'all'}
          onChange={(s) =>
            setParams((p) => {
              if (s === 'all') p.delete('status');
              else p.set('status', s);
              return p;
            })
          }
          options={[{ id: 'all', label: 'All statuses' }, ...STATUSES.map((s) => ({ id: s, label: statusLabel(s) }))]}
        />
      </div>
      {returns.isError ? (
        <Banner
          tone="danger"
          title="The returns couldn't be loaded."
          action={<Button onPress={() => void returns.refetch()}>Retry</Button>}
        >
          {returns.error instanceof ApiProblem ? returns.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Returns"
          columns={columns}
          rows={returns.data?.pages.flatMap((p) => p.data)}
          empty={
            <EmptyState title="No returns here.">
              {status === null ? 'Goods that come back from a shipped order are recorded here.' : 'Try another status.'}
            </EmptyState>
          }
        />
      )}
      {returns.hasNextPage && (
        <Button
          loading={returns.isFetchingNextPage}
          onPress={() => void returns.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

/** One return: what came back and why, and the sales manager's decision. */
export function ReturnDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const ret = useReturn(id);
  const steps = useReturnSteps(id);
  usePageTitle(ret.data?.number ?? 'Return');

  if (ret.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-48" />
        <Skeleton className="w-full max-w-md" />
      </div>
    );
  }
  if (ret.isError) {
    if (ret.error instanceof ApiProblem && ret.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The return couldn't be loaded."
        action={<Button onPress={() => void ret.refetch()}>Retry</Button>}
      >
        {ret.error instanceof ApiProblem ? ret.error.detail : ''}
      </Banner>
    );
  }

  const r = ret.data;
  const mayDecide = r.status === 'pending' && me !== undefined && me !== null && can(me, 'returns.approve');
  const problem = steps.approve.error instanceof ApiProblem ? steps.approve.error : null;
  const facts: [string, string][] = [
    ['Order', r.order_number],
    ['Customer', r.customer_name],
    ['Recorded', `${dateTime(r.created_at)}, by ${r.recorded_by_name}`],
    ...(r.decided_at === null
      ? []
      : ([[r.status === 'approved' ? 'Approved' : 'Rejected', dateTime(r.decided_at)]] as [string, string][])),
  ];

  return (
    <div className="flex flex-col gap-6">
      <Link to="/returns" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        All returns
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="font-mono text-xl font-semibold">
            <span className="sr-only">Return </span>
            {r.number}
          </h1>
          <StatusBadge subject="return" status={r.status} />
        </div>
        {mayDecide && (
          <div className="flex flex-wrap gap-3">
            <Button variant="primary" loading={steps.approve.isPending} onPress={() => steps.approve.mutate()}>
              Approve return
            </Button>
            <ReasonDialog
              trigger={<Button variant="danger">Reject return</Button>}
              title={`Reject ${r.number}?`}
              consequence="Nothing goes back on the shelf, and the goods can be recorded again later."
              confirm={`Reject ${r.number}`}
              onConfirm={(reason) => steps.reject.mutateAsync(reason)}
            />
          </div>
        )}
      </div>

      {problem !== null && <Banner tone="danger" title={problem.detail} />}
      {r.status === 'pending' && (
        <Banner tone="warning" title="Waiting for a sales manager.">
          Keep the goods aside: they go back on the shelf once the return is approved.
        </Banner>
      )}
      {r.status === 'approved' && <Banner tone="info" title="Back on the shelf." />}
      {r.status === 'rejected' && (
        <Banner tone="info" title="Rejected.">
          {r.rejection_reason}
        </Banner>
      )}

      <dl className="grid max-w-2xl gap-x-8 gap-y-3 sm:grid-cols-2">
        {facts.map(([term, value]) => (
          <div key={term} className="flex flex-col">
            <dt className="text-sm text-fg-muted">{term}</dt>
            <dd className={term === 'Order' ? 'font-mono' : undefined}>{value}</dd>
          </div>
        ))}
        <div className="flex flex-col sm:col-span-2">
          <dt className="text-sm text-fg-muted">Why it came back</dt>
          <dd>{r.reason}</dd>
        </div>
      </dl>

      <section aria-labelledby="returned-heading" className="flex flex-col gap-3">
        <h2 id="returned-heading" className="text-lg font-semibold">
          What came back
        </h2>
        <ul className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface">
          {(r.lines ?? []).map((l) => (
            <li key={l.product_id} className="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3">
              <span>
                {l.name} <span className="font-mono text-sm text-fg-muted">{l.sku}</span>
              </span>
              <span className="font-medium tabular-nums">{units(l.qty, l.unit)}</span>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

/** Warehouse staff find a shipped order by its number, then say what came back and why. */
export function RecordReturn() {
  usePageTitle('Record a return');
  const [typed, setTyped] = useState('');
  const [number, setNumber] = useState<string | null>(null);
  const order = useReturnable(number);

  return (
    <div className="flex max-w-2xl flex-col gap-6">
      <Link to="/returns" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        All returns
      </Link>
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Record a return</h1>
        <p className="text-fg-muted">
          Find the order the goods were shipped on. Its number is on the delivery receipt.
        </p>
      </div>
      <Form
        onSubmit={(e) => {
          e.preventDefault();
          setNumber(typed.trim() === '' ? null : typed.trim().toUpperCase());
        }}
        className="flex flex-wrap items-end gap-3"
      >
        <TextField
          label="Order number"
          placeholder="SO-2026-000123"
          value={typed}
          onChange={setTyped}
          isRequired
          maxLength={30}
          className="w-full sm:w-64"
        />
        <Button type="submit" loading={order.isFetching}>
          Find order
        </Button>
      </Form>
      {order.isError && (
        <Banner tone="danger" title={`No shipped order ${number ?? ''} from your warehouse.`}>
          Check the number on the delivery receipt.
        </Banner>
      )}
      {order.data !== undefined && <ReturnForm key={order.data.order_id} order={order.data} />}
    </div>
  );
}

function ReturnForm({ order }: { order: Returnable }) {
  const navigate = useNavigate();
  const record = useRecordReturn();
  const [qty, setQty] = useState<Record<number, number>>({});
  const [reason, setReason] = useState('');
  const lines = order.lines.filter((l) => (qty[l.product_id] ?? 0) > 0);
  const problem = record.error instanceof ApiProblem ? record.error : null;
  const nothingLeft = order.lines.every((l) => l.returnable === 0);

  return (
    <Form
      onSubmit={(e) => {
        e.preventDefault();
        record.mutate(
          {
            orderId: order.order_id,
            reason: reason.trim(),
            lines: lines.map((l) => ({ product_id: l.product_id, qty: qty[l.product_id] ?? 0 })),
          },
          { onSuccess: (r) => void navigate(`/returns/${r.id}`) },
        );
      }}
      className="flex flex-col gap-4 rounded-md border border-border bg-surface p-4"
    >
      <div className="flex flex-col gap-1">
        <h2 className="font-mono text-lg font-semibold">{order.order_number}</h2>
        <p className="text-fg-muted">
          {order.customer_name}
          {order.shipped_at !== null && `, shipped ${date(order.shipped_at)}`}
        </p>
      </div>
      {problem !== null && (
        <Banner tone="danger" title="The return couldn't be recorded.">
          {Array.isArray(problem.errors.lines) ? problem.errors.lines.join(' ') : problem.detail}
        </Banner>
      )}
      {nothingLeft ? (
        <p>Everything on this order has already come back, or is waiting for approval.</p>
      ) : (
        <>
          <ul aria-label="What came back" className="flex flex-col gap-4">
            {order.lines.map((l) => (
              <li key={l.product_id} className="flex flex-col gap-2">
                <p className="font-medium">
                  {l.name} <span className="font-mono text-sm text-fg-muted">{l.sku}</span>
                </p>
                <p className="text-sm text-fg-muted">
                  {units(l.shipped, l.unit)} shipped
                  {l.returned > 0 && `, ${l.returned} back already`}
                  {l.pending > 0 && `, ${l.pending} waiting for approval`}
                </p>
                {l.returnable > 0 ? (
                  <QuantityField
                    label={`Came back of ${l.name}`}
                    value={qty[l.product_id] ?? 0}
                    min={0}
                    onChange={(n) => setQty((q) => ({ ...q, [l.product_id]: Math.min(n, l.returnable) }))}
                  />
                ) : (
                  <p className="text-sm">Nothing more can come back.</p>
                )}
              </li>
            ))}
          </ul>
          <TextField
            label="Why it came back"
            isRequired
            maxLength={255}
            value={reason}
            onChange={setReason}
            {...(problem?.field('reason') !== undefined && { error: problem.field('reason') })}
          />
          <Button
            type="submit"
            variant="primary"
            loading={record.isPending}
            isDisabled={lines.length === 0 || reason.trim() === ''}
            className="self-start"
          >
            Record return
          </Button>
        </>
      )}
    </Form>
  );
}
