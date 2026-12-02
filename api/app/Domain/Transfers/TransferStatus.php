<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

enum TransferStatus: string
{
    case Open = 'open';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';
}
