import { ArrowLeft, Check, ScanBarcode, Undo2, UserRoundPen } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Form, Tab, TabList, TabPanel, Tabs } from 'react-aria-components';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { EmptyState } from '../components/EmptyState';
import { FormDialog } from '../components/FormDialog';
import { QuantityField } from '../components/QuantityField';
import { SelectField } from '../components/SelectField';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { TextField } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { remaining, units, usePickers, usePickList, usePickLists, usePicking, type ListFilter } from '../lib/picking';
import { usePageTitle } from '../lib/title';
import type { PickList, PickListLine } from '../lib/types';
import { NotFound } from './NotFound';

type TabDef = { id: string; label: string; filter: ListFilter; empty: string };

/**
 * The warehouse's work (docs/LIFECYCLE.md): lists to claim, lists being picked, and
 * picked lists waiting to be packed and shipped. Managers see every list and its state.
 */
export function PickLists() {
  usePageTitle('Pick lists');
  const me = useMe().data;
  const [params, setParams] = useSearchParams();
  const picker = me !== undefined && me !== null && can(me, 'pick_lists.work');
  const tabs: TabDef[] = picker
    ? [
        {
          id: 'mine',
          label: 'Mine',
          filter: { assigned: 'me', status: 'open' },
          empty: 'Nothing assigned to you. Claim a list to start.',
        },
        {
          id: 'unclaimed',
          label: 'To claim',
          filter: { assigned: 'none', status: 'open' },
          empty: 'Every open list has a picker.',
        },
        {
          id: 'picked',
          label: 'Picked',
          filter: { status: 'picked' },
          empty: 'No picked lists waiting to be packed or shipped.',
        },
      ]
    : [
        { id: 'open', label: 'Open', filter: { status: 'open' }, empty: 'No lists are being picked.' },
        {
          id: 'picked',
          label: 'Picked',
          filter: { status: 'picked' },
          empty: 'No picked lists waiting to be packed or shipped.',
        },
      ];
  const selected = tabs.find((t) => t.id === params.get('tab'))?.id ?? tabs[0]?.id ?? 'mine';

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Pick lists</h1>
        <p className="text-fg-muted">
          {picker
            ? 'Claim a list, scan what you pick, then pack and ship.'
            : 'What the warehouses are picking. Assigning pickers arrives with user management.'}
        </p>
      </div>
      <Tabs selectedKey={selected} onSelectionChange={(key) => setParams({ tab: String(key) }, { replace: true })}>
        <TabList aria-label="Pick lists" className="flex gap-1 border-b border-border">
          {tabs.map((t) => (
            <Tab
              key={t.id}
              id={t.id}
              className="-mb-px cursor-default border-b-2 border-transparent px-4 py-2 font-medium text-fg-muted hover:text-fg selected:border-accent selected:text-accent-text"
            >
              {t.label}
            </Tab>
          ))}
        </TabList>
        {tabs.map((t) => (
          <TabPanel key={t.id} id={t.id} className="pt-4 outline-none">
            <ListOf tab={t} picker={picker} />
          </TabPanel>
        ))}
      </Tabs>
    </div>
  );
}

function ListOf({ tab, picker }: { tab: TabDef; picker: boolean }) {
  const lists = usePickLists(tab.filter);
  const rows = lists.data?.pages.flatMap((p) => p.data);

  if (lists.isError) {
    return (
      <Banner
        tone="danger"
        title="The pick lists couldn't be loaded."
        action={<Button onPress={() => void lists.refetch()}>Retry</Button>}
      >
        {lists.error instanceof ApiProblem ? lists.error.detail : ''}
      </Banner>
    );
  }
  if (rows === undefined) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="h-20 w-full" />
        <Skeleton className="h-20 w-full" />
      </div>
    );
  }
  if (rows.length === 0) return <EmptyState title="Nothing here.">{tab.empty}</EmptyState>;

  return (
    <div className="flex flex-col gap-3">
      <ul aria-label={tab.label} className="flex flex-col gap-3">
        {rows.map((l) => (
          <ListCard key={l.id} list={l} claimable={picker && tab.id === 'unclaimed'} />
        ))}
      </ul>
      {lists.hasNextPage && (
        <Button loading={lists.isFetchingNextPage} onPress={() => void lists.fetchNextPage()} className="self-start">
          Load more
        </Button>
      )}
    </div>
  );
}

function ListCard({ list, claimable }: { list: PickList; claimable: boolean }) {
  const navigate = useNavigate();
  const { claim } = usePicking(list);
  const units = list.lines.reduce((sum, l) => sum + l.qty_to_pick, 0);
  const picked = list.lines.reduce((sum, l) => sum + l.qty_picked, 0);
  const problem = claim.error instanceof ApiProblem ? claim.error : null;

  return (
    <li className="flex flex-col gap-3 rounded-md border border-border bg-surface p-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link to={`/pick-lists/${list.id}`} className="font-mono font-semibold">
          {list.order_number}
        </Link>
        <StatusBadge subject="order" status={list.order_status} />
      </div>
      <p className="text-fg-muted">
        {list.lines.length === 1 ? '1 line' : `${list.lines.length} lines`}, {picked} of {units} units picked
        {list.assignee_name !== null && `, ${list.assignee_name}`}
      </p>
      {claimable && (
        <Button
          variant="primary"
          loading={claim.isPending}
          onPress={() => claim.mutate(undefined, { onSuccess: () => void navigate(`/pick-lists/${list.id}`) })}
          className="self-start"
        >
          Claim {list.order_number}
        </Button>
      )}
      {problem !== null && (
        <Banner
          tone="warning"
          title={problem.slug === 'already-claimed' ? 'Someone claimed it first.' : "It couldn't be claimed."}
        >
          {problem.detail}
        </Banner>
      )}
    </li>
  );
}

/**
 * One list, worked on a phone: scan a barcode (a scanner types it and presses Enter), say
 * how many, and the matching line counts up. Unpick corrects a line before packing.
 */
export function PickListDetail() {
  const id = Number(useParams().id);
  const me = useMe().data;
  const list = usePickList(id);
  usePageTitle(list.data ? `Pick ${list.data.order_number}` : 'Pick list');

  if (list.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-48" />
        <Skeleton className="h-24 w-full" />
      </div>
    );
  }
  if (list.isError) {
    if (list.error instanceof ApiProblem && list.error.status === 404) return <NotFound />;
    return (
      <Banner
        tone="danger"
        title="The pick list couldn't be loaded."
        action={<Button onPress={() => void list.refetch()}>Retry</Button>}
      >
        {list.error instanceof ApiProblem ? list.error.detail : ''}
      </Banner>
    );
  }

  const l = list.data;
  const mine = me !== undefined && me !== null && l.assigned_to === me.id;
  const worker = me !== undefined && me !== null && can(me, 'pick_lists.work');
  const assigner = me !== undefined && me !== null && can(me, 'pick_lists.assign');

  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-5">
      <Link to="/pick-lists" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Pick lists
      </Link>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="font-mono text-xl font-semibold">
          <span className="sr-only">Pick list for </span>
          {l.order_number}
        </h1>
        <StatusBadge subject="order" status={l.order_status} />
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-fg-muted">
          {l.assigned_to === null
            ? 'Nobody is picking it yet.'
            : mine
              ? 'Assigned to you.'
              : `${l.assignee_name ?? 'Another picker'} has it.`}
        </p>
        {assigner && l.status === 'open' && <AssignDialog list={l} />}
      </div>
      <Work list={l} mine={mine} worker={worker} />
    </div>
  );
}

/** A manager gives the list to one of its warehouse's pickers, taking it from whoever had it. */
function AssignDialog({ list }: { list: PickList }) {
  const [open, setOpen] = useState(false);
  const pickers = usePickers(list.id, open);
  const { assign } = usePicking(list);
  const [picker, setPicker] = useState<number | null>(null);
  const options = (pickers.data ?? []).map((p) => ({ id: p.id, label: p.name }));

  return (
    <FormDialog
      trigger={
        <Button icon={<UserRoundPen aria-hidden className="size-4" />}>
          {list.assigned_to === null ? 'Assign' : 'Reassign'}
        </Button>
      }
      title={`Assign ${list.order_number}`}
      submit="Assign"
      onOpen={() => {
        setOpen(true);
        setPicker(list.assigned_to);
      }}
      onSubmit={() => assign.mutateAsync(picker ?? 0)}
    >
      {(problem) => (
        <>
          {pickers.isSuccess && options.length === 0 ? (
            <Banner tone="warning" title="Nobody works in this list's warehouse." />
          ) : (
            <SelectField
              label="Picker"
              value={picker}
              onChange={setPicker}
              options={options}
              error={problem?.field('user_id')}
              hint={list.assigned_to === null ? undefined : 'Whatever they picked stays picked.'}
            />
          )}
        </>
      )}
    </FormDialog>
  );
}

function Work({ list, mine, worker }: { list: PickList; mine: boolean; worker: boolean }) {
  const steps = usePicking(list);
  const [barcode, setBarcode] = useState('');
  const [qty, setQty] = useState(1);
  const [notice, setNotice] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);
  const scan = useRef<HTMLInputElement>(null);
  const allPicked = list.lines.every((line) => remaining(line) === 0);
  const working = mine && list.status === 'open' && !allPicked;
  const problem = [steps.claim, steps.pick, steps.unpick, steps.pack, steps.unpack, steps.ship]
    .map((m) => m.error)
    .find((e) => e instanceof ApiProblem) as ApiProblem | undefined;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const code = barcode.trim().toUpperCase();
    const line = list.lines.find((x) => x.barcode === code && remaining(x) > 0);
    if (line === undefined) {
      const done = list.lines.some((x) => x.barcode === code);
      setNotice({ tone: 'danger', text: done ? `${code} is already fully picked.` : `${code} isn't on this list.` });
      return;
    }
    const take = Math.min(qty, remaining(line));
    steps.pick.mutate(
      { line: line.id, barcode: code, qty: take },
      {
        onSuccess: () => {
          setNotice({ tone: 'success', text: `Picked ${units(take, line.unit)} of ${line.name}.` });
          setBarcode('');
          setQty(1);
          scan.current?.focus();
        },
      },
    );
  };

  return (
    <>
      {worker && list.assigned_to === null && list.status === 'open' && (
        <Button
          variant="primary"
          loading={steps.claim.isPending}
          onPress={() => steps.claim.mutate()}
          className="self-start"
        >
          Claim this list
        </Button>
      )}

      {problem !== undefined && (
        <Banner tone={problem.slug === 'barcode-mismatch' ? 'warning' : 'danger'} title="That didn't go through.">
          {problem.detail}
        </Banner>
      )}
      <div aria-live="polite">{notice !== null && <Banner tone={notice.tone} title={notice.text} />}</div>

      {working && (
        <Form onSubmit={submit} className="flex flex-col gap-3 rounded-md border border-border bg-surface p-4">
          <h2 className="flex items-center gap-2 text-lg font-semibold">
            <ScanBarcode aria-hidden className="size-5" />
            Scan
          </h2>
          <TextField
            label="Barcode"
            hint="Scan it, or type it and press Enter."
            autoFocus
            autoComplete="off"
            value={barcode}
            onChange={setBarcode}
            inputRef={scan}
          />
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex flex-col gap-1">
              <span className="text-base font-medium text-fg-muted">How many</span>
              <QuantityField label="How many" value={qty} onChange={setQty} />
            </div>
            <Button type="submit" variant="primary" loading={steps.pick.isPending} isDisabled={barcode.trim() === ''}>
              Pick
            </Button>
          </div>
        </Form>
      )}

      <ul
        aria-label="Lines"
        className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface"
      >
        {list.lines.map((line) => (
          <Line
            key={line.id}
            line={line}
            canUnpick={mine && list.order_status === 'picking' && line.qty_picked > 0}
            onUnpick={() => steps.unpick.mutate(line.id)}
          />
        ))}
      </ul>

      {mine && list.order_status === 'picking' && allPicked && (
        <Button
          variant="primary"
          loading={steps.pack.isPending}
          onPress={() => steps.pack.mutate()}
          className="self-start"
        >
          Pack {list.order_number}
        </Button>
      )}
      {mine && list.order_status === 'packed' && (
        <div className="flex flex-wrap gap-3">
          <Button variant="primary" loading={steps.ship.isPending} onPress={() => steps.ship.mutate()}>
            Ship {list.order_number}
          </Button>
          <Button
            icon={<Undo2 aria-hidden className="size-4" />}
            loading={steps.unpack.isPending}
            onPress={() => steps.unpack.mutate()}
          >
            Unpack
          </Button>
        </div>
      )}
      {list.order_status === 'shipped' && (
        <Banner tone="success" title={`${list.order_number} has shipped.`}>
          The stock has left the warehouse.
        </Banner>
      )}
    </>
  );
}

function Line({ line, canUnpick, onUnpick }: { line: PickListLine; canUnpick: boolean; onUnpick: () => void }) {
  const done = remaining(line) === 0;

  return (
    <li className="flex flex-col gap-2 p-4">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="font-medium">{line.name}</p>
          <p className="flex flex-wrap gap-x-3 font-mono text-sm text-fg-subtle">
            <span>{line.sku}</span>
            <span>{line.barcode}</span>
          </p>
        </div>
        {done ? (
          <Badge tone="accent">
            <Check aria-hidden className="mr-1 size-3" />
            Done
          </Badge>
        ) : null}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="tabular text-md">
          <span className="font-semibold">{line.qty_picked}</span> of {units(line.qty_to_pick, line.unit)} picked
        </p>
        {canUnpick && (
          <Button icon={<Undo2 aria-hidden className="size-4" />} onPress={onUnpick} aria-label={`Unpick ${line.name}`}>
            Unpick
          </Button>
        )}
      </div>
    </li>
  );
}
