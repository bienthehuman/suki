import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money, type MoneyValue } from '../components/Money';
import { SelectField } from '../components/SelectField';
import { ApiProblem } from '../lib/api';
import { date, dateTime } from '../lib/format';
import {
  monthLabel,
  recentMonths,
  useAgingReport,
  useLowStockReport,
  useSalesReport,
  useStalePendingReport,
  waited,
} from '../lib/reports';
import { useWarehouses } from '../lib/stock';
import { usePageTitle } from '../lib/title';
import type { AgingBuckets, AgingReport, LowStockRow, SalesReport, StalePendingRow } from '../lib/types';

const REPORTS = [
  {
    path: '/reports/sales',
    title: 'Sales by customer',
    purpose: 'What each customer was invoiced, month by month. Void invoices are left out.',
  },
  {
    path: '/reports/ar-aging',
    title: 'Receivables aging',
    purpose: 'What each customer owes on unpaid invoices, by how late it is.',
  },
  {
    path: '/reports/low-stock',
    title: 'Low stock',
    purpose: 'What has fallen below its reorder point, how far, and what is on its way.',
  },
  {
    path: '/reports/stale-pending',
    title: 'Waiting for approval',
    purpose: 'Orders waiting for a credit decision too long, with the stock they hold.',
  },
];

/** The reports admins and sales managers can open. */
export function Reports() {
  usePageTitle('Reports');

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Reports</h1>
        <p className="text-fg-muted">Figures across all customers, in Manila time.</p>
      </div>
      <ul className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface">
        {REPORTS.map((r) => (
          <li key={r.path} className="flex flex-col gap-1 px-4 py-3">
            <Link to={r.path} className="self-start font-medium">
              {r.title}
            </Link>
            <p className="text-fg-muted">{r.purpose}</p>
          </li>
        ))}
      </ul>
    </div>
  );
}

function ReportPage({ title, intro, children }: { title: string; intro: ReactNode; children: ReactNode }) {
  usePageTitle(title);

  return (
    <div className="flex flex-col gap-5">
      <Link to="/reports" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Reports
      </Link>
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">{title}</h1>
        <p className="max-w-prose text-fg-muted">{intro}</p>
      </div>
      {children}
    </div>
  );
}

function LoadError({ error, retry, what }: { error: unknown; retry: () => void; what: string }) {
  return (
    <Banner tone="danger" title={`The ${what} couldn't be loaded.`} action={<Button onPress={retry}>Retry</Button>}>
      {error instanceof ApiProblem ? error.detail : ''}
    </Banner>
  );
}

/** An amount; zero shows as a dash, so the figures that matter stand out. Screen readers still hear ₱0.00. */
const strong = (value: MoneyValue, total: boolean) =>
  value.amount === 0 && !total ? (
    <>
      <span aria-hidden className="text-fg-muted">
        —
      </span>
      <span className="sr-only">{value.formatted}</span>
    </>
  ) : (
    <Money value={value} className={total ? 'font-semibold' : ''} />
  );

/** A customer's name on one line, so a wide table scrolls instead of growing tall. */
const name = (text: string, total: boolean) => (
  <span className={total ? 'font-semibold whitespace-nowrap' : 'whitespace-nowrap'}>{text}</span>
);

type SalesRow = { id: string; name: string; total: boolean; months: Record<string, MoneyValue>; sum: MoneyValue };

/** Sales per customer and month, with a range of up to 24 months. */
export function SalesReportPage() {
  const [params, setParams] = useSearchParams();
  const choices = recentMonths(36);
  const from = params.get('from');
  const to = params.get('to');
  const report = useSalesReport(from, to);
  const shown = report.data?.meta;
  const set = (key: 'from' | 'to', value: string) =>
    setParams(
      (p) => {
        p.set(key, value);
        if (!p.has(key === 'from' ? 'to' : 'from') && shown !== undefined)
          p.set(key === 'from' ? 'to' : 'from', shown[key === 'from' ? 'to' : 'from']);
        return p;
      },
      { replace: true },
    );
  const problem = report.error instanceof ApiProblem && report.error.status === 422 ? report.error : null;

  const rows = (data: SalesReport): SalesRow[] => [
    ...data.data.map((c) => ({
      id: String(c.customer_id),
      name: c.customer_name,
      total: false,
      months: Object.fromEntries(c.months.map((m) => [m.month, m.amount])),
      sum: c.total,
    })),
    ...(data.data.length > 0
      ? [
          {
            id: 'total',
            name: 'All customers',
            total: true,
            months: Object.fromEntries(data.meta.totals.map((m) => [m.month, m.amount])),
            sum: data.meta.total,
          },
        ]
      : []),
  ];
  const columns: ColumnDef<SalesRow>[] = [
    {
      id: 'customer',
      label: 'Customer',
      isRowHeader: true,
      render: (r) => name(r.name, r.total),
    },
    ...(shown?.months ?? []).map((m) => ({
      id: m,
      label: monthLabel(m),
      numeric: true,
      render: (r: SalesRow) => (r.months[m] === undefined ? '' : strong(r.months[m], r.total)),
    })),
    { id: 'sum', label: 'Total', numeric: true, render: (r) => strong(r.sum, true) },
  ];

  return (
    <ReportPage
      title="Sales by customer"
      intro="What each customer was invoiced in each month, by the invoice date in Manila. Void invoices are left out; paid and unpaid both count. Biggest customer first."
    >
      <div className="flex flex-wrap items-start gap-4">
        {(['from', 'to'] as const).map((key) => (
          <div key={key} className="w-full sm:w-44">
            <SelectField
              label={key === 'from' ? 'From' : 'To'}
              value={(key === 'from' ? from : to) ?? shown?.[key] ?? null}
              onChange={(m: string) => set(key, m)}
              options={choices.map((m) => ({ id: m, label: monthLabel(m) }))}
              error={key === 'to' ? (problem?.field('to') ?? problem?.field('from')) : undefined}
            />
          </div>
        ))}
      </div>
      {report.isError && problem === null ? (
        <LoadError error={report.error} retry={() => void report.refetch()} what="report" />
      ) : (
        <DataTable
          label="Sales by customer and month"
          columns={columns}
          rows={report.data === undefined ? undefined : rows(report.data)}
          empty={<EmptyState title="No sales in these months." />}
        />
      )}
    </ReportPage>
  );
}

const BUCKETS: { key: keyof Omit<AgingBuckets, 'total'>; label: string }[] = [
  { key: 'current', label: 'Not yet due' },
  { key: 'days_1_30', label: '1–30 days' },
  { key: 'days_31_60', label: '31–60 days' },
  { key: 'days_61_90', label: '61–90 days' },
  { key: 'over_90', label: 'Over 90 days' },
];

type AgingRow = AgingBuckets & { id: string; name: string; invoices: number; total_row: boolean };

/** What each customer owes today, by how late it is. */
export function AgingReportPage() {
  const report = useAgingReport();

  const rows = (data: AgingReport): AgingRow[] => [
    ...data.data.map((c) => ({ ...c, id: String(c.customer_id), name: c.customer_name, total_row: false })),
    ...(data.data.length > 0 ? [{ ...data.meta.totals, id: 'total', name: 'All customers', total_row: true }] : []),
  ];
  const columns: ColumnDef<AgingRow>[] = [
    {
      id: 'customer',
      label: 'Customer',
      isRowHeader: true,
      render: (r) => name(r.name, r.total_row),
    },
    { id: 'invoices', label: 'Invoices', numeric: true, render: (r) => r.invoices },
    ...BUCKETS.map((b) => ({
      id: b.key,
      label: b.label,
      numeric: true,
      render: (r: AgingRow) => strong(r[b.key], r.total_row),
    })),
    { id: 'total', label: 'Owed', numeric: true, render: (r) => strong(r.total, true) },
  ];

  return (
    <ReportPage
      title="Receivables aging"
      intro={
        <>
          What each customer owes on unpaid invoices
          {report.data === undefined ? '' : ` on ${date(`${report.data.meta.as_of}T00:00:00+08:00`)}`}, by days past the
          due date. Void invoices are left out. Who owes the most comes first.
        </>
      }
    >
      {report.isError ? (
        <LoadError error={report.error} retry={() => void report.refetch()} what="report" />
      ) : (
        <DataTable
          label="Receivables by days past due"
          columns={columns}
          rows={report.data === undefined ? undefined : rows(report.data)}
          empty={<EmptyState title="Nothing is owed." />}
        />
      )}
    </ReportPage>
  );
}

/** What has fallen below its reorder point, in every warehouse or one. */
export function LowStockReportPage() {
  const [params, setParams] = useSearchParams();
  const warehouseId = /^\d+$/.test(params.get('warehouse') ?? '') ? Number(params.get('warehouse')) : null;
  const warehouses = useWarehouses();
  const report = useLowStockReport(warehouseId);
  const rows = report.data?.data.map((r) => ({ ...r, id: `${r.warehouse_id}-${r.product_id}` }));

  const columns: ColumnDef<LowStockRow & { id: string }>[] = [
    { id: 'sku', label: 'SKU', render: (r) => <code className="font-mono text-sm whitespace-nowrap">{r.sku}</code> },
    {
      id: 'name',
      label: 'Product',
      isRowHeader: true,
      render: (r) => <Link to={`/stock/products/${r.product_id}`}>{r.name}</Link>,
    },
    {
      id: 'warehouse',
      label: 'Warehouse',
      render: (r) => <code className="font-mono text-sm">{r.warehouse_code}</code>,
    },
    { id: 'on_hand', label: 'On hand', numeric: true, render: (r) => r.on_hand },
    { id: 'reserved', label: 'Reserved', numeric: true, render: (r) => r.reserved },
    { id: 'available', label: 'Available', numeric: true, render: (r) => r.available },
    { id: 'reorder', label: 'Reorder at', numeric: true, render: (r) => r.reorder_point },
    { id: 'short', label: 'Short by', numeric: true, render: (r) => <span className="font-semibold">{r.short}</span> },
    { id: 'incoming', label: 'In transit', numeric: true, render: (r) => (r.incoming === 0 ? '' : r.incoming) },
  ];

  return (
    <ReportPage
      title="Low stock"
      intro="Products still for sale with less available than their reorder point, in active warehouses. Available is on hand less what open orders have reserved; in transit is what transfers are bringing. The shortest come first."
    >
      <div className="w-full sm:w-56">
        <SelectField
          label="Warehouse"
          value={warehouseId ?? 0}
          onChange={(id: number) =>
            setParams(
              (p) => {
                if (id === 0) p.delete('warehouse');
                else p.set('warehouse', String(id));
                return p;
              },
              { replace: true },
            )
          }
          options={[
            { id: 0, label: 'Every warehouse' },
            ...(warehouses.data ?? []).filter((w) => w.is_active).map((w) => ({ id: w.id, label: w.name })),
          ]}
        />
      </div>
      {report.isError ? (
        <LoadError error={report.error} retry={() => void report.refetch()} what="report" />
      ) : (
        <>
          {rows !== undefined && rows.length > 0 && (
            <p className="text-fg-muted" aria-live="polite">
              {rows.length} {rows.length === 1 ? 'product' : 'products'} below the reorder point
            </p>
          )}
          <DataTable
            label="Low stock"
            columns={columns}
            rows={rows}
            empty={
              <EmptyState title="Nothing is low.">Every product has at least its reorder point available.</EmptyState>
            }
          />
        </>
      )}
    </ReportPage>
  );
}

const WAITS = [
  { id: 12, label: '12 hours or more' },
  { id: 24, label: 'A day or more' },
  { id: 48, label: '2 days or more' },
  { id: 72, label: '3 days or more' },
  { id: 168, label: 'A week or more' },
];

/** Orders waiting for a credit decision too long, oldest first. */
export function StalePendingReportPage() {
  const [params, setParams] = useSearchParams();
  const hours = WAITS.find((w) => String(w.id) === params.get('hours'))?.id ?? 24;
  const report = useStalePendingReport(hours);

  const columns: ColumnDef<StalePendingRow>[] = [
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
    {
      id: 'customer',
      label: 'Customer',
      render: (o) => (
        <span className="flex flex-wrap items-center gap-2">
          {o.customer_name}
          {o.customer_on_hold && <Badge tone="warning">On hold</Badge>}
        </span>
      ),
    },
    {
      id: 'submitted',
      label: 'Submitted',
      render: (o) => <time dateTime={o.submitted_at}>{dateTime(o.submitted_at)}</time>,
    },
    {
      id: 'waiting',
      label: 'Waiting',
      render: (o) => <span className="font-semibold whitespace-nowrap">{waited(o.waiting_hours)}</span>,
    },
    { id: 'units', label: 'Units held', numeric: true, render: (o) => o.units },
    { id: 'total', label: 'Total', numeric: true, render: (o) => <Money value={o.total} /> },
  ];

  return (
    <ReportPage
      title="Waiting for approval"
      intro="Orders over the credit limit or from a customer on hold, still waiting for a sales manager. Their stock stays reserved while they wait. The longest wait comes first."
    >
      <div className="w-full sm:w-56">
        <SelectField
          label="Waiting"
          value={hours}
          onChange={(h: number) => setParams({ hours: String(h) }, { replace: true })}
          options={WAITS}
        />
      </div>
      {report.isError ? (
        <LoadError error={report.error} retry={() => void report.refetch()} what="report" />
      ) : (
        <DataTable
          label="Orders waiting for approval"
          columns={columns}
          rows={report.data?.data}
          empty={<EmptyState title="Nothing has waited that long." />}
        />
      )}
    </ReportPage>
  );
}
