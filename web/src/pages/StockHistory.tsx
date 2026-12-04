import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Plus, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Button as AriaButton, Label, ListBox, ListBoxItem, Popover, Select, SelectValue } from 'react-aria-components';
import { Link, useParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { FormDialog } from '../components/FormDialog';
import { ReasonDialog } from '../components/ReasonDialog';
import { inputClass, TextField } from '../components/TextField';
import { api, ApiProblem } from '../lib/api';
import { can, useMe } from '../lib/auth';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { dateTime } from '../lib/format';
import { MOVEMENT_LABELS, REVERSIBLE, useCorrections, useMovements } from '../lib/ledger';
import { useWarehouses } from '../lib/stock';
import { usePageTitle } from '../lib/title';
import type { Page, StockLevel, StockMovement } from '../lib/types';
import { NotFound } from './NotFound';

/**
 * One product's ledger: every movement that explains its stock, oldest first. An admin
 * corrects it here, by adjusting or reversing; nothing is ever edited or deleted.
 */
export function StockHistory() {
  const productId = Number(useParams().id);
  const me = useMe().data;
  const movements = useMovements(productId);
  const warehouses = useWarehouses();
  // One product's stock in each warehouse (the user's own, for warehouse staff), which also names it.
  const levels = useQuery({
    queryKey: ['stock', 'product', productId],
    queryFn: async () => (await api<Page<StockLevel>>('GET', `/stock-levels?product_id=${productId}&limit=100`)).data,
  });
  const product = { data: levels.data?.[0] };
  const corrections = useCorrections();
  const admin = me !== undefined && me !== null && can(me, 'stock.adjust');
  const name = product.data?.name ?? 'Product';
  usePageTitle(`${name} stock`);
  const warehouse = (id: number) => warehouses.data?.find((w) => w.id === id)?.code ?? '';

  if (movements.isError && movements.error instanceof ApiProblem && movements.error.status === 404) return <NotFound />;

  const rows = movements.data?.pages.flatMap((p) => p.data);
  const reversed = new Set((rows ?? []).map((m) => m.reverses_movement_id).filter((id): id is number => id !== null));
  const columns: ColumnDef<StockMovement>[] = [
    { id: 'when', label: 'When', render: (m) => dateTime(m.created_at) },
    {
      id: 'warehouse',
      label: 'Warehouse',
      render: (m) => <code className="font-mono text-sm">{warehouse(m.warehouse_id)}</code>,
    },
    {
      id: 'type',
      label: 'What',
      isRowHeader: true,
      render: (m) => (
        <span className="flex flex-wrap items-center gap-2">
          {MOVEMENT_LABELS[m.type]}
          {m.reverses_movement_id !== null && <Badge tone="neutral">Reversal</Badge>}
          {reversed.has(m.id) && <Badge tone="neutral">Reversed</Badge>}
        </span>
      ),
    },
    { id: 'qty', label: 'Change', numeric: true, render: (m) => (m.qty > 0 ? `+${m.qty}` : String(m.qty)) },
    {
      id: 'why',
      label: 'Why',
      render: (m) =>
        m.reference_type === 'order' && m.reference_id !== null ? (
          <Link to={`/orders/${m.reference_id}`}>Order</Link>
        ) : m.reference_type === 'stock_transfer' && m.reference_id !== null ? (
          <Link to={`/transfers/${m.reference_id}`}>Transfer</Link>
        ) : (
          (m.reason ?? '')
        ),
    },
    ...(admin
      ? [
          {
            id: 'reverse',
            label: 'Correct',
            render: (m: StockMovement) =>
              REVERSIBLE.includes(m.type) && m.reverses_movement_id === null && !reversed.has(m.id) ? (
                <ReasonDialog
                  trigger={
                    <Button
                      variant="ghost"
                      icon={<Undo2 aria-hidden className="size-4" />}
                      aria-label={`Reverse the ${MOVEMENT_LABELS[m.type].toLowerCase()} of ${dateTime(m.created_at)}`}
                    >
                      Reverse
                    </Button>
                  }
                  title="Reverse this movement?"
                  consequence={`Posts the opposite (${m.qty > 0 ? `−${m.qty}` : `+${-m.qty}`}) as an adjustment. The original stays in the ledger. A movement can be reversed once.`}
                  confirm="Reverse it"
                  onConfirm={(reason) => corrections.reverse.mutateAsync({ movement: m.id, reason })}
                />
              ) : null,
          },
        ]
      : []),
  ];

  return (
    <div className="flex flex-col gap-5">
      <Link to="/stock" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Stock
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">{name}</h1>
          {product.data && <code className="font-mono text-sm text-fg-subtle">{product.data.sku}</code>}
        </div>
        {admin && <AdjustDialog productId={productId} onAdjust={(input) => corrections.adjust.mutateAsync(input)} />}
      </div>
      {levels.data && levels.data.length > 0 && (
        <dl className="flex flex-wrap gap-x-8 gap-y-2">
          {levels.data.map((l) => (
            <div key={l.warehouse_id} className="flex flex-col">
              <dt className="text-sm text-fg-muted">{warehouse(l.warehouse_id)}</dt>
              <dd className="tabular">
                {l.on_hand} on hand, {l.reserved} reserved
              </dd>
            </div>
          ))}
        </dl>
      )}
      <p className="text-fg-muted">Oldest first. Every unit on hand is explained by these movements.</p>
      {movements.isError ? (
        <Banner
          tone="danger"
          title="The history couldn't be loaded."
          action={<Button onPress={() => void movements.refetch()}>Retry</Button>}
        >
          {movements.error instanceof ApiProblem ? movements.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Movements"
          columns={columns}
          rows={rows}
          empty={<EmptyState title="Nothing has moved yet." />}
        />
      )}
      {movements.hasNextPage && (
        <Button
          loading={movements.isFetchingNextPage}
          onPress={() => void movements.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

/** Damage, loss or found stock, with a reason: an adjustment movement, signed. */
function AdjustDialog({
  productId,
  onAdjust,
}: {
  productId: number;
  onAdjust: (input: { warehouse_id: number; product_id: number; qty: number; reason: string }) => Promise<unknown>;
}) {
  const density = useDensity();
  const warehouses = useWarehouses();
  const [warehouseId, setWarehouseId] = useState<number | null>(null);
  const [qty, setQty] = useState('');
  const [reason, setReason] = useState('');
  const parsed = /^[+-]?\d{1,7}$/.test(qty.trim()) ? Number(qty.trim()) : null;

  return (
    <FormDialog
      trigger={
        <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
          Adjust stock
        </Button>
      }
      title="Adjust stock"
      submit="Post adjustment"
      onOpen={() => {
        setWarehouseId(warehouses.data?.[0]?.id ?? null);
        setQty('');
        setReason('');
      }}
      onSubmit={() =>
        onAdjust({ warehouse_id: warehouseId ?? 0, product_id: productId, qty: parsed ?? 0, reason: reason.trim() })
      }
    >
      {(problem) => (
        <>
          <Select
            selectedKey={warehouseId}
            onSelectionChange={(k) => setWarehouseId(Number(k))}
            className="flex flex-col gap-1"
          >
            <Label className="text-base font-medium text-fg-muted">Warehouse</Label>
            <AriaButton className={cn(inputClass(density), 'text-left')}>
              <SelectValue />
            </AriaButton>
            <Popover className="w-(--trigger-width) rounded-md border border-border bg-surface shadow-float">
              <ListBox className="p-1 outline-none">
                {(warehouses.data ?? []).map((w) => (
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
          <TextField
            label="Change"
            hint="Plus for found stock, minus for damage or loss: +3 or -2."
            isRequired
            value={qty}
            onChange={setQty}
            error={
              qty !== '' && (parsed === null || parsed === 0)
                ? 'A whole number other than 0, like -2.'
                : problem?.field('qty')
            }
          />
          <TextField
            label="Reason"
            isRequired
            maxLength={255}
            value={reason}
            onChange={setReason}
            error={problem?.field('reason')}
          />
        </>
      )}
    </FormDialog>
  );
}
