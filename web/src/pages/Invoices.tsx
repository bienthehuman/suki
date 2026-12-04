import { ArrowLeft, FileDown } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { ReasonDialog } from '../components/ReasonDialog';
import { ReasonlessConfirm } from '../components/ReasonlessConfirm';
import { SelectField } from '../components/SelectField';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { date, dateTime } from '../lib/format';
import { pdfLink, useInvoice, useInvoices, useInvoiceSteps } from '../lib/invoices';
import { statusLabel } from '../lib/status';
import { usePageTitle } from '../lib/title';
import type { Invoice, InvoiceStatus } from '../lib/types';
import { NotFound } from './NotFound';

const STATUSES: InvoiceStatus[] = ['open', 'overdue', 'paid', 'void'];

/** Invoices the user may see, newest first, filtered by status. */
export function Invoices() {
  usePageTitle('Invoices');
  const me = useMe().data;
  const [params, setParams] = useSearchParams();
  const status = STATUSES.find((s) => s === params.get('status')) ?? null;
  const invoices = useInvoices(status);
  const staff = me?.role !== 'customer';

  const columns: ColumnDef<Invoice>[] = [
    {
      id: 'number',
      label: 'Invoice',
      isRowHeader: true,
      render: (i) => (
        <Link to={`/invoices/${i.id}`} className="font-mono text-sm whitespace-nowrap">
          {i.number}
        </Link>
      ),
    },
    ...(staff ? [{ id: 'customer', label: 'Customer', render: (i: Invoice) => i.customer_name }] : []),
    { id: 'status', label: 'Status', render: (i) => <StatusBadge subject="invoice" status={i.status} /> },
    { id: 'issued', label: 'Issued', render: (i) => date(i.issued_at) },
    { id: 'due', label: 'Due', render: (i) => dueDate(i.due_date) },
    { id: 'amount', label: 'Amount', numeric: true, render: (i) => <Money value={i.amount} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Invoices</h1>
        <p className="text-fg-muted">Newest first. An invoice is overdue the day after it is due.</p>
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
      {invoices.isError ? (
        <Banner
          tone="danger"
          title="The invoices couldn't be loaded."
          action={<Button onPress={() => void invoices.refetch()}>Retry</Button>}
        >
          {invoices.error instanceof ApiProblem ? invoices.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Invoices"
          columns={columns}
          rows={invoices.data?.pages.flatMap((p) => p.data)}
          empty={
            <EmptyState title="No invoices here.">
              {status === null ? 'Orders are invoiced once they ship.' : 'Try another status.'}
            </EmptyState>
          }
        />
      )}
      {invoices.hasNextPage && (
        <Button
          loading={invoices.isFetchingNextPage}
          onPress={() => void invoices.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

/** A due date is a calendar date in Manila, not an instant: shown as written. */
function dueDate(ymd: string) {
  return date(`${ymd}T12:00:00+08:00`);
}

/** One invoice: what is owed and by when, its PDF, and what managers and admins can do to it. */
export function InvoiceDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const invoice = useInvoice(id);
  const steps = useInvoiceSteps(id);
  const [pdfProblem, setPdfProblem] = useState<ApiProblem | null>(null);
  const [opening, setOpening] = useState(false);
  usePageTitle(invoice.data?.number ?? 'Invoice');

  if (invoice.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-48" />
        <Skeleton className="w-full max-w-md" />
      </div>
    );
  }
  if (invoice.isError) {
    if (invoice.error instanceof ApiProblem && invoice.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The invoice couldn't be loaded."
        action={<Button onPress={() => void invoice.refetch()}>Retry</Button>}
      >
        {invoice.error instanceof ApiProblem ? invoice.error.detail : ''}
      </Banner>
    );
  }

  const i = invoice.data;
  const unpaid = i.status === 'open' || i.status === 'overdue';
  const may = (permission: string) => me !== undefined && me !== null && can(me, permission);
  const problem = [steps.markPaid, steps.unmarkPaid].map((m) => m.error).find((e) => e instanceof ApiProblem) as
    ApiProblem | undefined;

  // The tab opens at once, while the press still counts as the user's, then gets the signed link.
  const openPdf = async () => {
    setPdfProblem(null);
    setOpening(true);
    const tab = window.open('', '_blank');
    try {
      const url = await pdfLink(i.id);
      if (tab === null) window.location.assign(url);
      else tab.location.href = url;
    } catch (e) {
      tab?.close();
      setPdfProblem(e instanceof ApiProblem ? e : null);
    } finally {
      setOpening(false);
    }
  };

  const facts: [string, React.ReactNode][] = [
    ['Customer', i.customer_name],
    ['Order', <Link to={`/orders/${i.order_id}`}>{i.order_number}</Link>],
    ['Issued', dateTime(i.issued_at)],
    ['Due', dueDate(i.due_date)],
    ...(i.paid_at === null ? [] : ([['Paid', dateTime(i.paid_at)]] as [string, string][])),
    ...(i.voided_at === null ? [] : ([['Voided', dateTime(i.voided_at)]] as [string, string][])),
  ];

  return (
    <div className="flex flex-col gap-6">
      <Link to="/invoices" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        All invoices
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="font-mono text-xl font-semibold">
            <span className="sr-only">Invoice </span>
            {i.number}
          </h1>
          <StatusBadge subject="invoice" status={i.status} />
        </div>
        <div className="flex flex-wrap gap-3">
          <Button icon={<FileDown aria-hidden className="size-4" />} loading={opening} onPress={() => void openPdf()}>
            Open PDF
          </Button>
          {unpaid && may('invoices.mark_paid') && (
            <Button variant="primary" loading={steps.markPaid.isPending} onPress={() => steps.markPaid.mutate()}>
              Mark paid
            </Button>
          )}
          {i.status === 'paid' && may('invoices.unmark_paid') && (
            <ReasonlessConfirm
              trigger={<Button>Mark unpaid</Button>}
              title={`Mark ${i.number} unpaid?`}
              consequence="It counts against the customer's credit again, from its due date."
              confirm="Mark unpaid"
              onConfirm={() => steps.unmarkPaid.mutateAsync()}
            />
          )}
          {unpaid && may('invoices.void') && (
            <ReasonDialog
              trigger={<Button variant="danger">Void invoice</Button>}
              title={`Void ${i.number}?`}
              consequence="Nothing is owed on it any more, and the order can be invoiced again under a new number. This number is never reused."
              confirm={`Void ${i.number}`}
              onConfirm={(reason) => steps.void.mutateAsync(reason)}
            />
          )}
        </div>
      </div>

      {problem !== undefined && <Banner tone="danger" title={problem.detail} />}
      {pdfProblem !== null && <Banner tone="danger" title={pdfProblem.detail} />}
      {i.status === 'overdue' && <Banner tone="warning" title="Overdue." />}
      {i.status === 'void' && (
        <Banner tone="info" title="Void.">
          {i.void_reason}
        </Banner>
      )}

      <div className="flex flex-col gap-1">
        <span className="text-sm text-fg-muted">Amount</span>
        <Money value={i.amount} className="text-2xl font-semibold" />
      </div>
      <dl className="grid max-w-2xl gap-x-8 gap-y-3 sm:grid-cols-3">
        {facts.map(([term, value]) => (
          <div key={term} className="flex flex-col">
            <dt className="text-sm text-fg-muted">{term}</dt>
            <dd>{value}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}
