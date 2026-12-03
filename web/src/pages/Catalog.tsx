import { Search, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { Input, Label, SearchField } from 'react-aria-components';
import { Link, useSearchParams } from 'react-router';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { Cart, useCartQuantities } from '../components/Cart';
import { CustomerPicker } from '../components/CustomerPicker';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { QuantityField } from '../components/QuantityField';
import { inputClass } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { useMe } from '../lib/auth';
import { useSetCart } from '../lib/cart';
import { useProducts } from '../lib/catalog';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { usePageTitle } from '../lib/title';
import type { Product } from '../lib/types';
import { useDebounced } from '../lib/useDebounced';

/**
 * The catalog with the prices and stock that apply to the customer, and the cart beside
 * it from 1280px (docs/DESIGN_SYSTEM.md › Layout). A customer user orders for their own
 * company; a rep chooses one of their customers first.
 */
export function Catalog() {
  usePageTitle('Catalog');
  const me = useMe().data;
  const density = useDensity();
  const [params, setParams] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const search = useDebounced(text.trim());

  const isRep = me?.role !== 'customer';
  const picked = params.get('customer');
  const customerId = isRep ? (picked === null ? null : Number(picked)) : null;
  const ready = !isRep || customerId !== null;

  const products = useProducts(search, customerId, ready);
  const inCart = useCartQuantities(customerId, ready);
  const setCart = useSetCart(customerId);
  const cartHref = `/cart${customerId === null ? '' : `?customer=${customerId}`}`;
  const catalogHref = `/catalog${customerId === null ? '' : `?customer=${customerId}`}`;
  const lineCount = Object.keys(inCart).length;

  const rows = products.data?.pages.flatMap((p) => p.data);
  const columns: ColumnDef<Product>[] = [
    { id: 'sku', label: 'SKU', render: (p) => <code className="font-mono text-sm whitespace-nowrap">{p.sku}</code> },
    {
      id: 'name',
      label: 'Product',
      isRowHeader: true,
      render: (p) => (
        <span className="flex flex-col">
          <span>{p.name}</span>
          <span className="text-sm text-fg-subtle">per {p.unit}</span>
        </span>
      ),
    },
    {
      id: 'price',
      label: 'Your price',
      numeric: true,
      render: (p) => (
        <span className="flex flex-col items-end">
          {p.price && <Money value={p.price} />}
          {(p.tiers ?? [])
            .filter((t) => t.min_qty > 1)
            .map((t) => (
              <span key={t.min_qty} className="text-sm whitespace-nowrap text-fg-subtle">
                {t.unit_price.formatted} from {t.min_qty}
              </span>
            ))}
        </span>
      ),
    },
    {
      id: 'available',
      label: 'Available',
      numeric: true,
      render: (p) =>
        p.available === undefined ? null : p.available > 0 ? (
          <span>{p.available}</span>
        ) : (
          <Badge tone="danger">Out of stock</Badge>
        ),
    },
    {
      id: 'order',
      label: 'Order',
      render: (p) =>
        inCart[p.id] === undefined ? (
          <Button
            onPress={() => setCart.mutate((lines) => ({ ...lines, [p.id]: 1 }))}
            isDisabled={p.available === 0}
            aria-label={`Add ${p.name}`}
          >
            Add
          </Button>
        ) : (
          <QuantityField
            label={`Quantity of ${p.name}`}
            value={inCart[p.id] ?? 1}
            onChange={(qty) => setCart.mutate((lines) => ({ ...lines, [p.id]: qty }))}
          />
        ),
    },
  ];

  return (
    <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
      <div className="flex min-w-0 flex-1 flex-col gap-5">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div className="flex flex-col gap-1">
            <h1 className="text-xl font-semibold">Catalog</h1>
            <p className="text-fg-muted">
              {isRep ? 'Prices and stock for the customer you choose.' : 'Your prices, and what can be ordered now.'}
            </p>
          </div>
          {ready && (
            <Link to={cartHref} className="inline-flex items-center gap-2 xl:hidden">
              <ShoppingCart aria-hidden className="size-4" />
              {lineCount === 0 ? 'Order' : `Order (${lineCount} ${lineCount === 1 ? 'line' : 'lines'})`}
            </Link>
          )}
        </div>

        {isRep && (
          <CustomerPicker
            value={customerId}
            onChange={(id) =>
              setParams((p) => {
                if (id === null) p.delete('customer');
                else p.set('customer', String(id));
                return p;
              })
            }
          />
        )}

        {!ready ? (
          <EmptyState title="Choose a customer to order for.">
            The catalog then shows their prices, and the stock in their warehouse.
          </EmptyState>
        ) : (
          <>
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
              className="flex max-w-md flex-col gap-1"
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

            {setCart.error instanceof ApiProblem && setCart.error.slug !== 'stale-draft' && (
              <Banner tone="danger" title="That change couldn't be saved.">
                {setCart.error.detail}
              </Banner>
            )}
            {products.isError ? (
              <Banner
                tone="danger"
                title="The catalog couldn't be loaded."
                action={<Button onPress={() => void products.refetch()}>Retry</Button>}
              >
                {products.error instanceof ApiProblem ? products.error.detail : ''}
              </Banner>
            ) : (
              <DataTable
                label="Products"
                columns={columns}
                rows={rows}
                empty={
                  <EmptyState title="No products match.">
                    {search === '' ? 'There is nothing for sale yet.' : 'Try another name, SKU or barcode.'}
                  </EmptyState>
                }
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
          </>
        )}
      </div>

      {ready && (
        <aside
          aria-labelledby="cart-heading"
          className="hidden w-96 shrink-0 flex-col gap-3 xl:sticky xl:top-16 xl:flex"
        >
          <h2 id="cart-heading" className="text-lg font-semibold">
            Your order
          </h2>
          <Cart customerId={customerId} catalogHref={catalogHref} />
        </aside>
      )}
    </div>
  );
}

/** The cart on its own page, below 1280px and from the catalog's "Order" link. */
export function CartPage() {
  usePageTitle('Your order');
  const me = useMe().data;
  const [params] = useSearchParams();
  const picked = params.get('customer');
  const customerId = me?.role === 'customer' || picked === null ? null : Number(picked);
  const catalogHref = `/catalog${customerId === null ? '' : `?customer=${customerId}`}`;

  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-4">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Your order</h1>
        <Link to={catalogHref}>Back to the catalog</Link>
      </div>
      {me?.role !== 'customer' && customerId === null ? (
        <EmptyState title="Choose a customer first." action={<Link to="/catalog">Go to the catalog</Link>} />
      ) : (
        <Cart customerId={customerId} catalogHref={catalogHref} />
      )}
    </div>
  );
}
