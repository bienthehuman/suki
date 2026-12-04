import { ArrowLeft, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { Badge } from '../../components/Badge';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { CheckboxField } from '../../components/CheckboxField';
import { DataTable, type ColumnDef } from '../../components/DataTable';
import { EmptyState } from '../../components/EmptyState';
import { FormDialog } from '../../components/FormDialog';
import { Money } from '../../components/Money';
import { ReasonlessConfirm } from '../../components/ReasonlessConfirm';
import { TextField } from '../../components/TextField';
import { useItemChanges, usePriceListItems, usePriceLists, useSavePriceList } from '../../lib/admin';
import { ApiProblem } from '../../lib/api';
import { parsePesos, pesosText } from '../../lib/money';
import { findProduct } from '../../lib/stock';
import { usePageTitle } from '../../lib/title';
import type { PriceList, PriceListItem } from '../../lib/types';
import { NotFound } from '../NotFound';

/** Price lists. A customer on a list pays its tier for the quantity ordered; otherwise the base price. */
export function PriceLists() {
  usePageTitle('Price lists');
  const lists = usePriceLists();
  const columns: ColumnDef<PriceList>[] = [
    {
      id: 'name',
      label: 'Price list',
      isRowHeader: true,
      render: (l) => (
        <span className="flex flex-wrap items-center gap-2">
          <Link to={`/price-lists/${l.id}`}>{l.name}</Link>
          {!l.is_active && <Badge tone="neutral">Inactive</Badge>}
        </span>
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Price lists</h1>
          <p className="text-fg-muted">
            Each list prices products by quantity. Orders already submitted keep their prices.
          </p>
        </div>
        <ListDialog list={null} />
      </div>
      {lists.isError ? (
        <Banner
          tone="danger"
          title="The price lists couldn't be loaded."
          action={<Button onPress={() => void lists.refetch()}>Retry</Button>}
        >
          {lists.error instanceof ApiProblem ? lists.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Price lists"
          columns={columns}
          rows={lists.data}
          empty={<EmptyState title="No price lists yet.">Add one, then give it tiers.</EmptyState>}
        />
      )}
    </div>
  );
}

function ListDialog({ list }: { list: PriceList | null }) {
  const save = useSavePriceList();
  const [name, setName] = useState(list?.name ?? '');
  const [active, setActive] = useState(list?.is_active ?? true);

  return (
    <FormDialog
      trigger={
        list === null ? (
          <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
            Add price list
          </Button>
        ) : (
          <Button icon={<Pencil aria-hidden className="size-4" />}>Rename or deactivate</Button>
        )
      }
      title={list === null ? 'Add a price list' : `Change ${list.name}`}
      submit={list === null ? 'Add price list' : 'Save changes'}
      onOpen={() => {
        setName(list?.name ?? '');
        setActive(list?.is_active ?? true);
      }}
      onSubmit={() =>
        save.mutateAsync({ id: list?.id ?? null, name: name.trim(), ...(list === null ? {} : { is_active: active }) })
      }
    >
      {(problem) => (
        <>
          <TextField label="Name" isRequired value={name} onChange={setName} error={problem?.field('name')} />
          {list !== null && (
            <CheckboxField isSelected={active} onChange={setActive}>
              Active
            </CheckboxField>
          )}
        </>
      )}
    </FormDialog>
  );
}

/** One price list and its tiers: a product's price from a minimum quantity. */
export function PriceListDetail() {
  const id = Number(useParams().id);
  const lists = usePriceLists();
  const items = usePriceListItems(id);
  const changes = useItemChanges(id);
  const list = lists.data?.find((l) => l.id === id);
  usePageTitle(list?.name ?? 'Price list');

  if (lists.isPending) return null;
  if (list === undefined) return <NotFound />;

  const rows = items.data?.pages
    .flatMap((p) => p.data)
    .sort((a, b) => a.sku.localeCompare(b.sku) || a.min_qty - b.min_qty);
  const columns: ColumnDef<PriceListItem>[] = [
    { id: 'sku', label: 'SKU', render: (i) => <code className="font-mono text-sm whitespace-nowrap">{i.sku}</code> },
    { id: 'name', label: 'Product', isRowHeader: true, render: (i) => i.name },
    { id: 'min', label: 'From', numeric: true, render: (i) => i.min_qty },
    { id: 'price', label: 'Unit price', numeric: true, render: (i) => <Money value={i.unit_price} /> },
    {
      id: 'actions',
      label: 'Change',
      render: (i) => (
        <span className="flex gap-1">
          <PriceDialog item={i} onSave={(unit_price) => changes.reprice.mutateAsync({ item: i.id, unit_price })} />
          <ReasonlessConfirm
            trigger={
              <Button
                variant="ghost"
                icon={<Trash2 aria-hidden className="size-4" />}
                aria-label={`Remove the tier for ${i.name} from ${i.min_qty}`}
              >
                Remove
              </Button>
            }
            title={`Remove this tier?`}
            consequence={`${i.name} from ${i.min_qty}: customers on this list pay the next tier down, or the base price. Submitted orders keep their prices.`}
            confirm="Remove tier"
            onConfirm={() => changes.remove.mutateAsync(i.id)}
          />
        </span>
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-5">
      <Link to="/price-lists" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Price lists
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-xl font-semibold">{list.name}</h1>
          {!list.is_active && <Badge tone="neutral">Inactive</Badge>}
        </div>
        <div className="flex flex-wrap gap-3">
          <ListDialog list={list} />
          <TierDialog onAdd={(input) => changes.add.mutateAsync(input)} />
        </div>
      </div>
      {!list.is_active && (
        <Banner tone="info" title="This list is inactive.">
          Its customers pay base prices until it is active again.
        </Banner>
      )}
      {items.isError ? (
        <Banner
          tone="danger"
          title="The tiers couldn't be loaded."
          action={<Button onPress={() => void items.refetch()}>Retry</Button>}
        >
          {items.error instanceof ApiProblem ? items.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Tiers"
          columns={columns}
          rows={rows}
          empty={
            <EmptyState title="No tiers yet.">Customers on this list pay base prices until you add some.</EmptyState>
          }
        />
      )}
      {items.hasNextPage && (
        <Button loading={items.isFetchingNextPage} onPress={() => void items.fetchNextPage()} className="self-start">
          Load more
        </Button>
      )}
    </div>
  );
}

function PriceDialog({ item, onSave }: { item: PriceListItem; onSave: (unitPrice: number) => Promise<unknown> }) {
  const [price, setPrice] = useState(pesosText(item.unit_price.amount));
  const parsed = parsePesos(price);

  return (
    <FormDialog
      trigger={
        <Button
          variant="ghost"
          icon={<Pencil aria-hidden className="size-4" />}
          aria-label={`Change the price for ${item.name} from ${item.min_qty}`}
        >
          Price
        </Button>
      }
      title={`${item.name}, from ${item.min_qty}`}
      submit="Save price"
      onOpen={() => setPrice(pesosText(item.unit_price.amount))}
      onSubmit={() => onSave(parsed ?? -1)}
    >
      {(problem) => (
        <TextField
          label="Unit price (₱)"
          inputMode="decimal"
          isRequired
          autoFocus
          value={price}
          onChange={setPrice}
          error={price !== '' && parsed === null ? 'Pesos, like 313.88.' : problem?.field('unit_price')}
        />
      )}
    </FormDialog>
  );
}

/** A new tier: the product by its code, the quantity it starts at, and its price. */
function TierDialog({
  onAdd,
}: {
  onAdd: (input: { product_id: number; min_qty: number; unit_price: number }) => Promise<unknown>;
}) {
  const [code, setCode] = useState('');
  const [min, setMin] = useState('1');
  const [price, setPrice] = useState('');
  const [notFound, setNotFound] = useState(false);
  const parsed = parsePesos(price);

  return (
    <FormDialog
      trigger={
        <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
          Add tier
        </Button>
      }
      title="Add a tier"
      submit="Add tier"
      onOpen={() => {
        setCode('');
        setMin('1');
        setPrice('');
        setNotFound(false);
      }}
      onSubmit={async () => {
        const product = await findProduct(code);
        setNotFound(product === null);
        if (product === null) throw new Error('not found');
        return onAdd({
          product_id: product.id,
          min_qty: /^\d+$/.test(min) ? Number(min) : -1,
          unit_price: parsed ?? -1,
        });
      }}
    >
      {(problem) => (
        <>
          <TextField
            label="Product"
            hint="Its SKU or barcode."
            isRequired
            autoFocus
            value={code}
            onChange={setCode}
            error={notFound ? `No single product matches ${code.trim()}.` : problem?.field('product_id')}
          />
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField
              label="From quantity"
              inputMode="numeric"
              isRequired
              value={min}
              onChange={setMin}
              error={problem?.field('min_qty')}
            />
            <TextField
              label="Unit price (₱)"
              inputMode="decimal"
              isRequired
              value={price}
              onChange={setPrice}
              error={price !== '' && parsed === null ? 'Pesos, like 313.88.' : problem?.field('unit_price')}
            />
          </div>
        </>
      )}
    </FormDialog>
  );
}
