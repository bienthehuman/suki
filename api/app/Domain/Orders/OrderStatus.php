<?php

declare(strict_types=1);

namespace App\Domain\Orders;

enum OrderStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Picking = 'picking';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Invoiced = 'invoiced';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';

    /** @return list<self> statuses whose orders hold a stock reservation (docs/LIFECYCLE.md) */
    public static function reserving(): array
    {
        return [self::PendingApproval, self::Approved, self::Picking, self::Packed];
    }

    /** @return list<self> statuses whose orders count toward credit exposure by themselves; an invoiced order counts through its invoice (docs/LIFECYCLE.md) */
    public static function exposing(): array
    {
        return [...self::reserving(), self::Shipped];
    }
}
