import { useSearchParams } from 'react-router';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { EmptyState } from '../../components/EmptyState';
import { SelectField } from '../../components/SelectField';
import { Skeleton } from '../../components/Skeleton';
import { TextField } from '../../components/TextField';
import { ApiProblem } from '../../lib/api';
import { useAuditLogs } from '../../lib/audit';
import { dateTime } from '../../lib/format';
import { usePageTitle } from '../../lib/title';
import type { AuditLogEntry } from '../../lib/types';
import { useDebounced } from '../../lib/useDebounced';

/** The kinds of record the log names, as AuditLogger writes them. */
const SUBJECTS: { id: string; label: string }[] = [
  { id: 'order', label: 'Orders' },
  { id: 'pick_list', label: 'Pick lists' },
  { id: 'invoice', label: 'Invoices' },
  { id: 'order_return', label: 'Returns' },
  { id: 'customer', label: 'Customers' },
  { id: 'product', label: 'Products' },
  { id: 'price_list', label: 'Price lists' },
  { id: 'warehouse', label: 'Warehouses' },
  { id: 'stock_transfer', label: 'Transfers' },
  { id: 'user', label: 'Users' },
];

const subjectLabel = (type: string) => SUBJECTS.find((s) => s.id === type)?.label.replace(/s$/, '') ?? type;

/** Every audited action, newest first, with what it changed (admins). */
export function AuditLog() {
  usePageTitle('Audit log');
  const [params, setParams] = useSearchParams();
  const subjectType = SUBJECTS.find((s) => s.id === params.get('type'))?.id ?? null;
  const subjectId = params.get('id') ?? '';
  const action = params.get('action') ?? '';
  const typedId = useDebounced(subjectId.trim());
  const typedAction = useDebounced(action.trim());
  const badAction = action.trim() !== '' && !/^[a-z_]+\.([a-z_]+)?$/.test(action.trim());
  // A half-typed action isn't sent: the list stays as it was until the action makes sense.
  const logs = useAuditLogs({
    subjectType,
    subjectId: subjectType === null ? '' : typedId,
    action: /^[a-z_]+\.([a-z_]+)?$/.test(typedAction) ? typedAction : '',
  });
  const rows = logs.data?.pages.flatMap((p) => p.data);
  const set = (key: string, value: string) =>
    setParams(
      (p) => {
        if (value === '' || value === 'all') p.delete(key);
        else p.set(key, value);
        return p;
      },
      { replace: true },
    );

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Audit log</h1>
        <p className="text-fg-muted">
          Everything people did, newest first, with what it changed. Nothing here can be edited or deleted.
        </p>
      </div>
      <div className="flex flex-wrap items-start gap-4">
        <div className="w-full sm:w-48">
          <SelectField
            label="Record"
            value={subjectType ?? 'all'}
            onChange={(t) => {
              set('type', t);
              if (t === 'all') set('id', '');
            }}
            options={[{ id: 'all', label: 'Every kind' }, ...SUBJECTS]}
          />
        </div>
        {subjectType !== null && (
          <TextField
            label="Record id"
            value={subjectId}
            onChange={(v) => set('id', v)}
            inputMode="numeric"
            className="w-full sm:w-32"
            {...(subjectId !== '' && !/^\d+$/.test(subjectId) && { error: 'A number.' })}
          />
        )}
        <TextField
          label="Action"
          placeholder="order.cancelled or order."
          value={action}
          onChange={(v) => set('action', v)}
          className="w-full sm:w-64"
          {...(badAction && { error: 'Like order.cancelled, or order. for all of them.' })}
        />
      </div>

      {logs.isError ? (
        <Banner
          tone="danger"
          title="The audit log couldn't be loaded."
          action={<Button onPress={() => void logs.refetch()}>Retry</Button>}
        >
          {logs.error instanceof ApiProblem ? logs.error.detail : ''}
        </Banner>
      ) : rows === undefined ? (
        <div aria-busy="true" className="flex flex-col gap-2">
          <Skeleton className="w-full" />
          <Skeleton className="w-full" />
        </div>
      ) : rows.length === 0 ? (
        <EmptyState title="Nothing logged here.">Try another record or action.</EmptyState>
      ) : (
        <ol
          aria-label="Audit log"
          className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface"
        >
          {rows.map((r) => (
            <Entry key={r.id} entry={r} />
          ))}
        </ol>
      )}
      {logs.hasNextPage && (
        <Button loading={logs.isFetchingNextPage} onPress={() => void logs.fetchNextPage()} className="self-start">
          Load more
        </Button>
      )}
    </div>
  );
}

function Entry({ entry: r }: { entry: AuditLogEntry }) {
  const changes = r.before !== null || r.after !== null;

  return (
    <li className="flex flex-col gap-2 px-4 py-3">
      <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <p>
          <span className="font-medium">{r.actor_name ?? 'Suki'}</span>{' '}
          <code className="font-mono text-sm">{r.action}</code>
          {r.subject_id !== null && (
            <span className="text-fg-muted">
              {' '}
              on {subjectLabel(r.subject_type).toLowerCase()} {r.subject_id}
            </span>
          )}
        </p>
        <time dateTime={r.created_at} className="text-sm text-fg-muted">
          {dateTime(r.created_at)}
        </time>
      </div>
      {changes && (
        <details className="text-sm">
          <summary className="cursor-pointer text-fg-muted">What changed</summary>
          <div className="mt-2 grid gap-3 sm:grid-cols-2">
            {(['before', 'after'] as const).map((side) => (
              <div key={side} className="flex flex-col gap-1">
                <span className="font-medium">{side === 'before' ? 'Before' : 'After'}</span>
                <pre className="overflow-x-auto rounded-sm bg-canvas p-2 font-mono text-sm">
                  {r[side] === null ? '—' : JSON.stringify(r[side], null, 2)}
                </pre>
              </div>
            ))}
          </div>
          {r.ip !== null && <p className="mt-2 text-fg-muted">From {r.ip}</p>}
        </details>
      )}
    </li>
  );
}
