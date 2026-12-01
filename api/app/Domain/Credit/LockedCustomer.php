<?php

declare(strict_types=1);

namespace App\Domain\Credit;

use App\Models\Customer;

/**
 * Proof that the current transaction holds this customer's row, and locked it
 * before reading anything else. Only CustomerTransaction makes one.
 */
final readonly class LockedCustomer
{
    public function __construct(public Customer $customer) {}
}
