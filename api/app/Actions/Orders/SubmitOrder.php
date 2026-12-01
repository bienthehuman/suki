<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Credit\CheckCredit;
use App\Actions\Credit\CustomerTransaction;
use App\Actions\Pricing\PriceOrder;
use App\Actions\Pricing\QuoteOrder;
use App\Actions\Stock\ReserveStock;
use App\Auth\Permission;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\OrderTransitions;
use App\Domain\Stock\InsufficientStock;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Turns a draft into a promise: stock reserved, prices fixed, credit checked and, if
 * approved, a pick list. One transaction, all or nothing.
 *
 * The order of the steps matters on every database (docs/LIFECYCLE.md): lock the
 * customer, reserve, lock the order, read and decide, and only then write.
 */
final class SubmitOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly OrderLines $orderLines,
        private readonly CustomerTransaction $transaction,
        private readonly ReserveStock $reserve,
        private readonly QuoteOrder $quote,
        private readonly CheckCredit $credit,
        private readonly PriceOrder $price,
        private readonly CreatePickList $pickList,
        private readonly AuditLogger $audit,
    ) {}

    /** @param int $version the version the caller saw: what they saw is what they submit */
    public function handle(int $orderId, int $version, User $actor): Order
    {
        $draft = $this->access->find($actor, $orderId, Permission::OrdersSubmit);
        ReplaceDraftLines::assertDraft($draft, $version); // only saves locking for nothing; the check that counts is below
        // Read before the transaction, because reserving comes before any plain read.
        // The version, checked again under the lock, proves they are still the lines.
        $lines = $this->orderLines->of($draft);

        return $this->transaction->run($draft->customer_id, function (LockedCustomer $locked) use ($draft, $version, $lines, $actor): Order {
            $short = null;
            try {
                $this->reserve->handle($draft->warehouse_id, $lines);
            } catch (InsufficientStock $e) {
                $short = $e;
            }

            $order = Order::query()->lockForUpdate()->findOrFail($draft->id);
            ReplaceDraftLines::assertDraft($order, $version); // a second submit is told so, not "out of stock"

            if ($short !== null) {
                throw $short;
            }

            if (! $locked->customer->is_active) {
                throw ValidationException::withMessages(['customer_id' => 'This customer is not active.']);
            }
            $this->orderLines->checkActive($lines);

            $quote = $this->quote->handle($order, $locked->customer);
            $decision = $this->credit->handle($locked, $quote->total);

            if (! OrderTransitions::allows($order->status, $decision->status, 'SubmitOrder')) {
                throw new InvalidTransition(errors: ['status' => $order->status->value]);
            }

            $toPick = $order->lines()->orderBy('id')->get();
            // Nothing below may read order rows again, except by primary key.
            $this->price->handle($order, $quote);
            $approved = $decision->status === OrderStatus::Approved;
            $order->forceFill(['status' => $decision->status, 'submitted_at' => now(), 'approved_at' => $approved ? now() : null])->save();

            if ($approved) {
                $this->pickList->handle($order, $toPick);
            }

            $this->audit->record('order.submitted', $order, $actor, ['status' => OrderStatus::Draft->value], [
                'status' => $decision->status->value,
                'total' => $quote->total->centavos,
                'exposure' => $decision->exposure->centavos,
                'credit_limit' => $decision->limit->centavos,
                'on_hold' => $decision->onHold,
            ]);

            return $order->refresh();
        });
    }
}
