<?php

declare(strict_types=1);

namespace App\Domain\Orders;

enum PickListStatus: string
{
    case Open = 'open';
    case Picked = 'picked';
    case Voided = 'voided';
}
