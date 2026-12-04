<?php

declare(strict_types=1);

namespace App\Domain\Returns;

/** A return waits for a sales manager, who approves it (the goods go back on the shelf) or rejects it. */
enum ReturnStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
