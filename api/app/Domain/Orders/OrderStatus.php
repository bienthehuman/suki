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
}
