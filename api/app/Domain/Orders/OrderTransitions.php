<?php

declare(strict_types=1);

namespace App\Domain\Orders;

/** Every allowed status change. Mirrors docs/LIFECYCLE.md (doc-matched by a test). */
final class OrderTransitions
{
    /** @return list<array{OrderStatus, OrderStatus, string}> from, to, action */
    public static function all(): array
    {
        return [
            [OrderStatus::Draft, OrderStatus::Approved, 'SubmitOrder'],
            [OrderStatus::Draft, OrderStatus::PendingApproval, 'SubmitOrder'],
            [OrderStatus::PendingApproval, OrderStatus::Approved, 'ApproveOrder'],
            [OrderStatus::PendingApproval, OrderStatus::Rejected, 'RejectOrder'],
            [OrderStatus::Approved, OrderStatus::Picking, 'RecordPick'],
            [OrderStatus::Picking, OrderStatus::Packed, 'PackOrder'],
            [OrderStatus::Packed, OrderStatus::Picking, 'UnpackOrder'],
            [OrderStatus::Packed, OrderStatus::Shipped, 'ShipOrder'],
            [OrderStatus::Shipped, OrderStatus::Invoiced, 'InvoiceOrder'],
            [OrderStatus::Invoiced, OrderStatus::Shipped, 'VoidInvoice'],
            [OrderStatus::Draft, OrderStatus::Cancelled, 'CancelOrder'],
            [OrderStatus::PendingApproval, OrderStatus::Cancelled, 'CancelOrder'],
            [OrderStatus::Approved, OrderStatus::Cancelled, 'CancelOrder'],
            [OrderStatus::Picking, OrderStatus::Cancelled, 'CancelOrder'],
            [OrderStatus::Packed, OrderStatus::Cancelled, 'CancelOrder'],
        ];
    }

    public static function allows(OrderStatus $from, OrderStatus $to, string $action): bool
    {
        return in_array([$from, $to, $action], self::all(), true);
    }
}
