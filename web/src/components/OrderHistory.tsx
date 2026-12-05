import { Banner } from './Banner';
import { Button } from './Button';
import { Skeleton } from './Skeleton';
import { ApiProblem } from '../lib/api';
import { eventActor, eventText, useOrderHistory } from '../lib/audit';
import { dateTime } from '../lib/format';

/** What happened to an order and who did it, oldest first, from the audit log. */
export function OrderHistory({ orderId }: { orderId: number }) {
  const history = useOrderHistory(orderId);

  return (
    <section aria-labelledby="history-heading" className="flex flex-col gap-3">
      <h2 id="history-heading" className="text-lg font-semibold">
        History
      </h2>
      {history.isPending ? (
        <div aria-busy="true" className="flex flex-col gap-2">
          <Skeleton className="w-full max-w-md" />
          <Skeleton className="w-full max-w-sm" />
        </div>
      ) : history.isError ? (
        <Banner
          tone="danger"
          title="The history couldn't be loaded."
          action={<Button onPress={() => void history.refetch()}>Retry</Button>}
        >
          {history.error instanceof ApiProblem ? history.error.detail : ''}
        </Banner>
      ) : (
        <ol aria-label="What happened" className="flex flex-col border-l-2 border-border pl-4">
          {history.data.map((e) => (
            <li key={e.id} className="relative flex flex-col gap-0.5 pb-4 last:pb-0">
              <span aria-hidden className="absolute top-2 -left-5.25 size-2 rounded-full bg-fg-muted" />
              <p>
                <span className="font-medium">{eventActor(e)}</span> {eventText(e)}
                {e.reason !== null && <span className="text-fg-muted">: {e.reason}</span>}
              </p>
              <time dateTime={e.at} className="text-sm text-fg-muted">
                {dateTime(e.at)}
              </time>
            </li>
          ))}
        </ol>
      )}
    </section>
  );
}
