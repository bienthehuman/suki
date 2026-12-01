<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Credit\CustomerTransaction;
use App\Auth\Permission;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\StaleDraft;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Takes the customer lock like everything that writes a draft, so a draft can't change while it is being submitted. */
final class ReplaceDraftLines
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly OrderLines $orderLines,
        private readonly CustomerTransaction $transaction,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  int  $version  the version the caller last saw
     * @param  array<int, int>  $lines  productId => qty
     */
    public function handle(int $orderId, int $version, array $lines, User $actor): Order
    {
        $customerId = $this->access->find($actor, $orderId, Permission::OrdersCreate)->customer_id;
        $this->orderLines->check($lines);

        return $this->transaction->run($customerId, function () use ($orderId, $version, $lines, $actor): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            self::assertDraft($order, $version);

            // Read, then write by primary key: on SQL Server a delete that scans would
            // wait for other orders' rows while holding this one's.
            $before = $this->orderLines->of($order);
            OrderLine::query()->whereKey($order->lines()->pluck('id')->all())->delete();
            $this->orderLines->insert($order, $lines);
            $order->version++;
            $order->save();
            $this->audit->record('order.lines_replaced', $order, $actor, ['lines' => $before], ['lines' => $lines, 'version' => $order->version]);

            return $order->refresh();
        });
    }

    public static function assertDraft(Order $order, int $version): void
    {
        if ($order->status !== OrderStatus::Draft) {
            throw new InvalidTransition('Only a draft can be changed or submitted.', ['status' => $order->status->value]);
        }

        if ($order->version !== $version) {
            throw new StaleDraft('Someone else changed this draft. Reload it and try again.', ['version' => $order->version]);
        }
    }
}
