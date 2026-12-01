<?php

declare(strict_types=1);

namespace App\Domain\Invoices;

/** Worked out from the dates, never stored. */
enum InvoiceStatus: string
{
    case Open = 'open';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Void = 'void';
}
