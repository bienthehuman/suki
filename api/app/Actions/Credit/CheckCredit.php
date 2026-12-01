<?php

declare(strict_types=1);

namespace App\Actions\Credit;

use App\Domain\Credit\CreditDecision;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Money;

/** Decides whether an order needs a manager. The order itself must still be a draft. */
final class CheckCredit
{
    public function __construct(private readonly CreditExposure $exposure) {}

    public function handle(LockedCustomer $locked, Money $order): CreditDecision
    {
        $customer = $locked->customer;

        return CreditDecision::make($customer->credit_limit, $this->exposure->handle($customer->id), $order, $customer->is_on_hold);
    }
}
