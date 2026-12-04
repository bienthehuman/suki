import type { Customer } from '../lib/types';
import { Badge } from './Badge';
import { Money } from './Money';

/**
 * A customer's credit as it stands now: limit, what is open against it, and what is left.
 * Below zero is over the limit, said in words as well as colour.
 */
export function CreditSummary({ customer }: { customer: Customer }) {
  const over = customer.available_credit.amount < 0;

  return (
    <dl className="grid max-w-md grid-cols-2 gap-x-4 gap-y-2">
      <dt className="text-fg-muted">Credit limit</dt>
      <dd className="text-right">
        <Money value={customer.credit_limit} />
      </dd>
      <dt className="text-fg-muted">Open orders and unpaid invoices</dt>
      <dd className="text-right">
        <Money value={customer.exposure} />
      </dd>
      <dt className="font-medium">Available</dt>
      <dd className="flex items-center justify-end gap-2 font-semibold">
        {over && <Badge tone="danger">Over the limit</Badge>}
        <Money value={customer.available_credit} className={over ? 'text-danger' : ''} />
      </dd>
      {customer.is_on_hold && (
        <>
          <dt className="text-fg-muted">Hold</dt>
          <dd className="flex flex-col items-end gap-1">
            <Badge tone="warning">On hold</Badge>
            {customer.hold_reason !== null && <span className="text-sm text-fg-muted">{customer.hold_reason}</span>}
          </dd>
        </>
      )}
    </dl>
  );
}
