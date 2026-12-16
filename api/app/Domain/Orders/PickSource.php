<?php

declare(strict_types=1);

namespace App\Domain\Orders;

/** How a pick's barcode reached the server: the warehouse app's camera, a scanner typing it (wedge), or keyed in by hand. */
enum PickSource: string
{
    case Camera = 'camera';
    case Wedge = 'wedge';
    case Manual = 'manual';
}
