<?php

declare(strict_types=1);

namespace App\Domain\Stock;

enum MovementType: string
{
    case Receipt = 'receipt';
    case Shipment = 'shipment';
    case Return = 'return';
    case Adjustment = 'adjustment';
    case Count = 'count';
    /** Leaves the source warehouse when a transfer ships. */
    case TransferOut = 'transfer_out';
    /** Arrives at the destination when a transfer is received. */
    case TransferIn = 'transfer_in';
}
