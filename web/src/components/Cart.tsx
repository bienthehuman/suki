import { Trash2 } from 'lucide-react';
import { Button as AriaButton } from 'react-aria-components';
import { Link } from 'react-router';
import { ApiProblem } from '../lib/api';
import { linesOf, useCart, useSetCart, useSubmitCart } from '../lib/cart';
import { statusLabel } from '../lib/status';
import type { Order, ShortLine } from '../lib/types';
import { Banner } from './Banner';
import { Button } from './Button';
import { EmptyState } from './EmptyState';
import { Money } from './Money';
import { QuantityField } from './QuantityField';
import { Skeleton } from './Skeleton';

type Props = {
  customerId: number | null;
  /** Where the buyer adds products, for the empty state. */
  catalogHref: string;
};

/**
 * The cart: the customer's draft order (docs/DESIGN_SYSTEM.md › UX states). Quantities save
 * as they change. Prices are fixed when it is submitted, so there is no total before then:
 * the client never does money arithmetic.
 */
export function Cart({ customerId, catalogHref }: Props) {
  const cart = useCart(customerId);
  const setCart = useSetCart(customerId);
  const submit = useSubmitCart(customerId);

  const stale = problemOf(setCart.error)?.slug === 'stale-draft' || problemOf(submit.error)?.slug === 'stale-draft';
  const submitProblem = problemOf(submit.error);
  const short = new Map<number, ShortLine>(
    submitProblem?.slug === 'insufficient-stock'
      ? (submitProblem.errors.lines as ShortLine[]).map((l) => [l.product_id, l])
      : [],
  );

  if (submit.data) {
    return <Submitted order={submit.data} catalogHref={catalogHref} onDone={() => submit.reset()} />;
  }
  if (cart.isPending) {
    return (
      <div aria-busy="true" className="flex flex-col gap-3">
        <Skeleton className="w-1/2" />
        <Skeleton className="w-full" />
        <Skeleton className="w-3/4" />
      </div>
    );
  }
  if (cart.isError) {
    return (
      <Banner
        tone="danger"
        title="The cart couldn't be loaded."
        action={<Button onPress={() => void cart.refetch()}>Retry</Button>}
      >
        {problemOf(cart.error)?.detail}
      </Banner>
    );
  }

  const order = cart.data;
  if (order === null || order.lines.length === 0) {
    return (
      <EmptyState title="Your order is empty." action={<Link to={catalogHref}>Browse the catalog</Link>}>
        Add products from the catalog. They're saved as you go.
      </EmptyState>
    );
  }

  const change = (productId: number, qty: number) => setCart.mutate((lines) => ({ ...lines, [productId]: qty }));
  const remove = (productId: number) =>
    setCart.mutate((lines) => Object.fromEntries(Object.entries(lines).filter(([id]) => Number(id) !== productId)));

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-baseline justify-between gap-3">
        <code className="font-mono text-sm text-fg-subtle">{order.number}</code>
        <span className="text-sm text-fg-muted">
          {order.lines.length === 1 ? '1 line' : `${order.lines.length} lines`}
        </span>
      </div>

      {stale && (
        <Banner tone="warning" title="Someone else changed this order.">
          It's been reloaded with their changes. Check it before you submit.
        </Banner>
      )}
      {short.size > 0 && (
        <Banner tone="danger" title={submitProblem?.detail ?? "Some lines can't be reserved."}>
          Change the quantities marked below, or remove those lines.
        </Banner>
      )}
      {submitProblem !== undefined &&
        submitProblem.slug !== 'insufficient-stock' &&
        submitProblem.slug !== 'stale-draft' && (
          <Banner tone="danger" title="The order couldn't be submitted.">
            {submitProblem.detail}
          </Banner>
        )}

      <ul
        aria-label="Order lines"
        className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface"
      >
        {order.lines.map((line) => {
          const s = short.get(line.product_id);
          return (
            <li key={line.product_id} className="flex flex-col gap-2 p-3">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-medium">{line.name}</p>
                  <code className="font-mono text-sm whitespace-nowrap text-fg-subtle">{line.sku}</code>
                </div>
                <AriaButton
                  aria-label={`Remove ${line.name}`}
                  onPress={() => remove(line.product_id)}
                  className="inline-flex size-8 shrink-0 items-center justify-center rounded-sm text-fg-muted hover:bg-surface-2 hover:text-danger"
                >
                  <Trash2 aria-hidden className="size-4" />
                </AriaButton>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <QuantityField
                  label={`Quantity of ${line.name}`}
                  value={line.qty}
                  onChange={(qty) => change(line.product_id, qty)}
                />
                <span className="text-sm text-fg-muted">{line.unit}</span>
              </div>
              {s !== undefined && (
                <div className="flex flex-wrap items-center gap-3 text-danger-text">
                  <p className="text-sm">{s.available > 0 ? `Only ${s.available} available.` : 'None available.'}</p>
                  {s.available > 0 ? (
                    <Button size="md" onPress={() => change(line.product_id, s.available)}>
                      Set to {s.available}
                    </Button>
                  ) : (
                    <Button size="md" variant="danger" onPress={() => remove(line.product_id)}>
                      Remove
                    </Button>
                  )}
                </div>
              )}
            </li>
          );
        })}
      </ul>

      <Banner tone="info" title="Prices are fixed when you submit.">
        You'll see the total, at your prices, on the submitted order.
      </Banner>
      <Button
        variant="primary"
        loading={submit.isPending}
        isDisabled={setCart.isPending}
        onPress={() => submit.mutate()}
        className="w-full"
      >
        Submit order
      </Button>
    </div>
  );
}

function Submitted({ order, catalogHref, onDone }: { order: Order; catalogHref: string; onDone: () => void }) {
  const pending = order.status === 'pending_approval';

  return (
    <div className="flex flex-col gap-4">
      <Banner tone={pending ? 'warning' : 'success'} title={`Order ${order.number} submitted.`}>
        {pending
          ? 'It is over the credit limit or the account is on hold, so a sales manager will review it before it is picked.'
          : 'It is approved, and the stock is reserved for it.'}
      </Banner>
      <dl className="grid grid-cols-2 gap-x-4 gap-y-1">
        <dt className="text-fg-muted">Status</dt>
        <dd>{statusLabel(order.status)}</dd>
        <dt className="text-fg-muted">Total</dt>
        <dd>{order.total && <Money value={order.total} className="font-semibold" />}</dd>
      </dl>
      <Link to={catalogHref} onClick={onDone}>
        Start another order
      </Link>
    </div>
  );
}

function problemOf(error: unknown): ApiProblem | undefined {
  return error instanceof ApiProblem ? error : undefined;
}

/** The cart's quantity for a product, for the catalog rows. */
export function useCartQuantities(customerId: number | null, enabled = true) {
  return linesOf(useCart(customerId, enabled).data);
}
