import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money, type MoneyValue } from '../components/Money';
import { SelectField } from '../components/SelectField';
import { ApiProblem } from '../lib/api';
import { date } from '../lib/format';
import { monthLabel, recentMonths, useAgingReport, useSalesReport } from '../lib/reports';
import { usePageTitle } from '../lib/title';
import type { AgingBuckets, AgingReport, SalesReport } from '../lib/types';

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
