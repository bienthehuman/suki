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
}
