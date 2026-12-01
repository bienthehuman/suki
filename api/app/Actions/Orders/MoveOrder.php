<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\OrderTransitions;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Changes an order's status, if the table in docs/LIFECYCLE.md allows it, and audits it. Internal: the caller holds the order's row. */
final class MoveOrder
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function check(Order $order, OrderStatus $to, string $action): void
    {
        if (! OrderTransitions::allows($order->status, $to, $action)) {
            throw new InvalidTransition("An order that is {$order->status->value} can't become {$to->value}.", ['status' => $order->status->value]);
        }
    }

    /**
     * @param  array<string, mixed>  $columns  other columns that change with the status
     * @param  array<string, mixed>  $notes  more to keep in the audit row
     */
    public function handle(Order $order, OrderStatus $to, string $action, User $actor, array $columns = [], array $notes = []): void
    {
        $this->check($order, $to, $action);
        $from = $order->status;
        $order->forceFill(['status' => $to, ...$columns])->save();
        $this->audit->record('order.'.$to->value, $order, $actor, ['status' => $from->value], ['status' => $to->value, 'by' => $action, ...$notes]);
    }
}
