import { FileUp, Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Input, Label, SearchField } from 'react-aria-components';
import { Link, useSearchParams } from 'react-router';
import { Badge } from '../../components/Badge';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { CheckboxField } from '../../components/CheckboxField';
import { DataTable, type ColumnDef } from '../../components/DataTable';
import { EmptyState } from '../../components/EmptyState';
import { FormDialog } from '../../components/FormDialog';
import { Money } from '../../components/Money';
import { inputClass, TextField } from '../../components/TextField';
import { useAdminProducts, useSaveProduct } from '../../lib/admin';
import { can, useMe } from '../../lib/auth';
import { ApiProblem } from '../../lib/api';
import { cn } from '../../lib/cn';
import { useDensity } from '../../lib/density';
import { parsePesos, pesosText } from '../../lib/money';
import { usePageTitle } from '../../lib/title';
import type { Product } from '../../lib/types';
import { useDebounced } from '../../lib/useDebounced';

/** The catalog, for sale or not. Products are deactivated, never deleted (docs/API.md). */
export function Products() {
  usePageTitle('Products');
  const me = useMe().data;
  const mayImport = me !== undefined && me !== null && can(me, 'imports.run');
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const search = useDebounced(text.trim());
  const products = useAdminProducts(search);

  const columns: ColumnDef<Product>[] = [
    { id: 'sku', label: 'SKU', render: (p) => <code className="font-mono text-sm whitespace-nowrap">{p.sku}</code> },
    {
      id: 'name',
      label: 'Product',
      isRowHeader: true,
      render: (p) => (
        <span className="flex flex-wrap items-center gap-2">
          {p.name}
          {!p.is_active && <Badge tone="neutral">Not for sale</Badge>}
        </span>
      ),
    },
    { id: 'unit', label: 'Unit', render: (p) => p.unit },
    { id: 'price', label: 'Base price', numeric: true, render: (p) => (p.price ? <Money value={p.price} /> : '') },
    { id: 'reorder', label: 'Reorder at', numeric: true, render: (p) => p.reorder_point ?? '' },
    { id: 'edit', label: 'Change', render: (p) => <ProductDialog product={p} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Products</h1>
          <p className="text-fg-muted">
            Base prices, before any price list. A product is taken off sale, never deleted.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-4">
          {mayImport && (
            <Link to="/products/import" className="inline-flex items-center gap-2">
              <FileUp aria-hidden className="size-5" />
              Import from CSV
            </Link>
          )}
          <ProductDialog product={null} />
        </div>
      </div>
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
      {products.isError ? (
        <Banner
          tone="danger"
          title="The products couldn't be loaded."
          action={<Button onPress={() => void products.refetch()}>Retry</Button>}
        >
          {products.error instanceof ApiProblem ? products.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Products"
          columns={columns}
          rows={products.data?.pages.flatMap((p) => p.data)}
          empty={<EmptyState title="No products match.">Try another name, SKU or barcode, or add one.</EmptyState>}
        />
      )}
      {products.hasNextPage && (
        <Button
          loading={products.isFetchingNextPage}
          onPress={() => void products.fetchNextPage()}
          className="self-start"
        >
          Load more
        </Button>
      )}
    </div>
  );
}

type Draft = {
  sku: string;
  barcode: string;
  name: string;
  unit: string;
  price: string;
  reorder: string;
  active: boolean;
};

const draftOf = (p: Product | null): Draft => ({
  sku: p?.sku ?? '',
  barcode: p?.barcode ?? '',
  name: p?.name ?? '',
  unit: p?.unit ?? '',
  price: p?.price ? pesosText(p.price.amount) : '',
  reorder: String(p?.reorder_point ?? 0),
  active: p?.is_active ?? true,
});

/** Add a product, or change one (null adds). */
function ProductDialog({ product }: { product: Product | null }) {
  const save = useSaveProduct();
  const [d, setD] = useState<Draft>(() => draftOf(product));
  const set = (key: keyof Draft) => (value: string | boolean) => setD((x) => ({ ...x, [key]: value }));
  const price = parsePesos(d.price);
  const reorder = /^\d{1,7}$/.test(d.reorder.trim()) ? Number(d.reorder) : null;

  return (
    <FormDialog
      trigger={
        product === null ? (
          <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
            Add product
          </Button>
        ) : (
          <Button
            variant="ghost"
            icon={<Pencil aria-hidden className="size-4" />}
            aria-label={`Change ${product.name}`}
          >
            Change
          </Button>
        )
      }
      title={product === null ? 'Add a product' : `Change ${product.name}`}
      submit={product === null ? 'Add product' : 'Save changes'}
      onOpen={() => setD(draftOf(product))}
      onSubmit={() =>
        save.mutateAsync({
          id: product?.id ?? null,
          input: {
            sku: d.sku.trim(),
            barcode: d.barcode.trim(),
            name: d.name.trim(),
            unit: d.unit.trim(),
            // Invalid entries are sent as -1, so the API's own 422 explains them.
            base_price: price ?? -1,
            reorder_point: reorder ?? -1,
            ...(product === null ? {} : { is_active: d.active }),
          },
        })
      }
    >
      {(problem) => (
        <>
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField label="SKU" isRequired value={d.sku} onChange={set('sku')} error={problem?.field('sku')} />
            <TextField
              label="Barcode"
              isRequired
              value={d.barcode}
              onChange={set('barcode')}
              error={problem?.field('barcode')}
            />
          </div>
          <TextField label="Name" isRequired value={d.name} onChange={set('name')} error={problem?.field('name')} />
          <div className="grid gap-4 sm:grid-cols-3">
            <TextField
              label="Unit"
              hint="case, sack, pack"
              isRequired
              value={d.unit}
              onChange={set('unit')}
              error={problem?.field('unit')}
            />
            <TextField
              label="Base price (₱)"
              inputMode="decimal"
              isRequired
              value={d.price}
              onChange={set('price')}
              error={d.price !== '' && price === null ? 'Pesos, like 313.88.' : problem?.field('base_price')}
            />
            <TextField
              label="Reorder at"
              inputMode="numeric"
              isRequired
              value={d.reorder}
              onChange={set('reorder')}
              error={reorder === null ? 'A whole number.' : problem?.field('reorder_point')}
            />
          </div>
          {product !== null && (
            <CheckboxField isSelected={d.active} onChange={set('active')}>
              For sale
            </CheckboxField>
          )}
        </>
      )}
    </FormDialog>
  );
}
