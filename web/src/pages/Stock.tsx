import { ArrowLeft, ClipboardList, PackagePlus, ScanBarcode, Search, Trash2 } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Button as AriaButton, Checkbox, Form, Input, Label, SearchField } from 'react-aria-components';
import { Link, useSearchParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { QuantityField } from '../components/QuantityField';
import { inputClass, TextField } from '../components/TextField';
import { api, ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { findProduct, useStockLevels, useStockPost, useWarehouses } from '../lib/stock';
import { usePageTitle } from '../lib/title';
import type { Page, Product, StockLevel } from '../lib/types';
import { useDebounced } from '../lib/useDebounced';

const low = (l: StockLevel) => l.available < l.reorder_point;

/** On hand, reserved and available, with what has fallen below its reorder point. */
export function Stock() {
  usePageTitle('Stock');
  const me = useMe().data;
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const search = useDebounced(text.trim());
  const belowReorder = params.get('low') === '1';
  const levels = useStockLevels(search, belowReorder);
  const warehouses = useWarehouses();
  const ownWarehouse = me?.role === 'warehouse';
  const name = (id: number) => warehouses.data?.find((w) => w.id === id)?.code ?? '';

  const columns: ColumnDef<StockLevel & { id: string }>[] = [
    { id: 'sku', label: 'SKU', render: (l) => <code className="font-mono text-sm whitespace-nowrap">{l.sku}</code> },
    {
      id: 'name',
      label: 'Product',
      isRowHeader: true,
      render: (l) => (
        <span className="flex flex-wrap items-center gap-2">
          <Link to={`/stock/products/${l.product_id}`}>{l.name}</Link>
          {!l.is_active && <Badge tone="neutral">Not for sale</Badge>}
        </span>
      ),
    },
    ...(ownWarehouse
      ? []
      : [
          {
            id: 'warehouse',
            label: 'Warehouse',
            render: (l: StockLevel) => <code className="font-mono text-sm">{name(l.warehouse_id)}</code>,
          },
        ]),
    { id: 'on_hand', label: 'On hand', numeric: true, render: (l) => l.on_hand },
    { id: 'reserved', label: 'Reserved', numeric: true, render: (l) => l.reserved },
    {
      id: 'available',
      label: 'Available',
      numeric: true,
      render: (l) => (
        <span className="inline-flex items-center justify-end gap-2">
          {l.available === 0 ? <Badge tone="danger">Out</Badge> : low(l) ? <Badge tone="warning">Low</Badge> : null}
          {l.available}
        </span>
      ),
    },
    { id: 'reorder', label: 'Reorder at', numeric: true, render: (l) => l.reorder_point },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Stock</h1>
          <p className="text-fg-muted">
            Available is on hand less what orders have reserved.{' '}
            {ownWarehouse ? 'Your warehouse only.' : 'Every warehouse.'}
          </p>
        </div>
        <div className="flex flex-wrap gap-3">
          {me && can(me, 'stock.receive') && (
            <Link to="/stock/receive" className="inline-flex items-center gap-2">
              <PackagePlus aria-hidden className="size-5" />
              Receive
            </Link>
          )}
          {me && can(me, 'stock.count') && (
            <Link to="/stock/count" className="inline-flex items-center gap-2">
              <ClipboardList aria-hidden className="size-5" />
              Count
            </Link>
          )}
        </div>
      </div>
      <div className="flex flex-wrap items-end gap-4">
        <SearchField
          value={text}
          onChange={(v) => {
            setText(v);
            setParams(
              (p) => {
                if (v === '') p.delete('q');
                else p.set('q', v);
                return p;
              },
              { replace: true },
            );
          }}
          className="flex w-full max-w-md flex-col gap-1"
        >
          <Label className="text-base font-medium text-fg-muted">Search</Label>
          <div className="relative">
            <Search
              aria-hidden
              className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-fg-subtle"
            />
            <Input placeholder="Name, SKU or barcode" className={cn(inputClass(density), 'pl-8')} />
          </div>
        </SearchField>
        <Checkbox
          isSelected={belowReorder}
          onChange={(on) =>
            setParams((p) => {
              if (on) p.set('low', '1');
              else p.delete('low');
              return p;
            })
          }
          className="group flex min-h-8 items-center gap-2"
        >
          <span
            aria-hidden
            className="flex size-4 items-center justify-center rounded-sm border border-border-strong bg-surface group-selected:border-accent group-selected:bg-accent"
          >
            <span className="hidden size-2 rounded-sm bg-on-accent group-selected:block" />
          </span>
          Below the reorder point only
        </Checkbox>
      </div>
      {levels.isError ? (
        <Banner
          tone="danger"
          title="The stock couldn't be loaded."
          action={<Button onPress={() => void levels.refetch()}>Retry</Button>}
        >
          {levels.error instanceof ApiProblem ? levels.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Stock levels"
          columns={columns}
          rows={levels.data?.pages
            .flatMap((p) => p.data)
            .map((l) => ({ ...l, id: `${l.product_id}:${l.warehouse_id}` }))}
          empty={
            <EmptyState title="Nothing matches.">
              {belowReorder ? 'Everything is above its reorder point.' : 'Try another name, SKU or barcode.'}
            </EmptyState>
          }
        />
      )}
      {levels.hasNextPage && (
        <Button loading={levels.isFetchingNextPage} onPress={() => void levels.fetchNextPage()} className="self-start">
          Load more
        </Button>
      )}
    </div>
  );
}

type Kind = 'receive' | 'count';
type Entry = { product: Product; qty: number; onHand?: number };

const WORDS: Record<Kind, { title: string; intro: string; qty: string; submit: string; done: (n: number) => string }> =
  {
    receive: {
      title: 'Receive stock',
      intro: 'Scan each product as it comes off the truck, with how many arrived.',
      qty: 'Received',
      submit: 'Receive',
      done: (n) => `Received ${n === 1 ? '1 line' : `${n} lines`}. On hand has gone up.`,
    },
    count: {
      title: 'Count stock',
      intro: 'Scan each product on the shelf and say how many are there. Only the differences are posted.',
      qty: 'Counted',
      submit: 'Post the count',
      done: (n) =>
        n === 0
          ? 'Everything matched what was on record. Nothing posted.'
          : `Posted ${n === 1 ? '1 difference' : `${n} differences`}.`,
    },
  };

/** Receiving and counting share one screen: scan to add a line, set how many, post. */
export function StockEntry({ kind }: { kind: Kind }) {
  const words = WORDS[kind];
  usePageTitle(words.title);
  const post = useStockPost(kind === 'receive' ? 'stock-receipts' : 'stock-counts');
  const [code, setCode] = useState('');
  const [lines, setLines] = useState<Entry[]>([]);
  const [finding, setFinding] = useState(false);
  const [notice, setNotice] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);
  const scan = useRef<HTMLInputElement>(null);
  const problem = post.error instanceof ApiProblem ? post.error : null;

  const add = async (e: FormEvent) => {
    e.preventDefault();
    setFinding(true);
    try {
      const product = await findProduct(code);
      if (product === null) {
        setNotice({ tone: 'danger', text: `No single product matches ${code.trim()}.` });
        return;
      }
      if (lines.some((l) => l.product.id === product.id)) {
        setNotice({ tone: 'danger', text: `${product.name} is already on the list. Change its quantity there.` });
        return;
      }
      // A count shows what is on record, so the counter sees the difference they are posting.
      const onHand =
        kind === 'count'
          ? (
              await api<Page<StockLevel>>('GET', `/stock-levels?search=${encodeURIComponent(product.sku)}&limit=5`)
            ).data.find((l) => l.product_id === product.id)?.on_hand
          : undefined;
      setLines((ls) => [
        ...ls,
        { product, qty: kind === 'count' ? (onHand ?? 0) : 1, ...(onHand === undefined ? {} : { onHand }) },
      ]);
      setNotice(null);
      setCode('');
    } catch (err) {
      setNotice({
        tone: 'danger',
        text: err instanceof ApiProblem ? err.detail : "The product couldn't be looked up.",
      });
    } finally {
      setFinding(false);
      scan.current?.focus();
    }
  };

  const submit = () =>
    post.mutate(
      lines.map((l) => ({ product_id: l.product.id, qty: l.qty })),
      {
        onSuccess: (movements) => {
          setNotice({ tone: 'success', text: words.done(kind === 'count' ? movements.length : lines.length) });
          setLines([]);
          scan.current?.focus();
        },
      },
    );

  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-5">
      <Link to="/stock" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Stock
      </Link>
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">{words.title}</h1>
        <p className="text-fg-muted">{words.intro}</p>
      </div>

      <div aria-live="polite">{notice !== null && <Banner tone={notice.tone} title={notice.text} />}</div>
      {problem !== null && (
        <Banner
          tone="danger"
          title={
            problem.slug === 'count-below-reserved'
              ? 'That count is below what orders have reserved.'
              : "It couldn't be posted."
          }
        >
          {problem.detail}
        </Banner>
      )}

      <Form
        onSubmit={(e) => void add(e)}
        className="flex flex-col gap-3 rounded-md border border-border bg-surface p-4"
      >
        <h2 className="flex items-center gap-2 text-lg font-semibold">
          <ScanBarcode aria-hidden className="size-5" />
          Add a product
        </h2>
        <TextField
          label="Barcode or SKU"
          hint="Scan it, or type it and press Enter."
          autoFocus
          autoComplete="off"
          value={code}
          onChange={setCode}
          inputRef={scan}
        />
        <Button type="submit" loading={finding} isDisabled={code.trim() === ''} className="self-start">
          Add
        </Button>
      </Form>

      {lines.length === 0 ? (
        <EmptyState title="No lines yet.">Scan the first product to start.</EmptyState>
      ) : (
        <>
          <ul
            aria-label="Lines"
            className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface"
          >
            {lines.map((line) => (
              <li key={line.product.id} className="flex flex-col gap-2 p-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="font-medium">{line.product.name}</p>
                    <code className="font-mono text-sm text-fg-subtle">{line.product.sku}</code>
                  </div>
                  <AriaButton
                    aria-label={`Remove ${line.product.name}`}
                    onPress={() => setLines((ls) => ls.filter((l) => l.product.id !== line.product.id))}
                    className="inline-flex size-10 shrink-0 items-center justify-center rounded-sm text-fg-muted hover:bg-surface-2 hover:text-danger"
                  >
                    <Trash2 aria-hidden className="size-5" />
                  </AriaButton>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                  <span className="text-fg-muted">{words.qty}</span>
                  <QuantityField
                    label={`${words.qty} of ${line.product.name}`}
                    value={line.qty}
                    min={kind === 'count' ? 0 : 1}
                    onChange={(qty) =>
                      setLines((ls) => ls.map((l) => (l.product.id === line.product.id ? { ...l, qty } : l)))
                    }
                  />
                  {line.onHand !== undefined && <span className="tabular text-fg-muted">On record: {line.onHand}</span>}
                </div>
              </li>
            ))}
          </ul>
          <Button variant="primary" loading={post.isPending} onPress={submit} className="w-full">
            {words.submit} ({lines.length === 1 ? '1 line' : `${lines.length} lines`})
          </Button>
        </>
      )}
    </div>
  );
}
