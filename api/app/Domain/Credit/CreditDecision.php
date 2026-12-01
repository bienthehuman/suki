<?php

declare(strict_types=1);

namespace App\Domain\Credit;

use App\Domain\Money;
use App\Domain\Orders\OrderStatus;

/** What the credit check saw and decided. The figures go in the audit row. */
final readonly class CreditDecision
{
    private function __construct(public OrderStatus $status, public Money $exposure, public Money $limit, public bool $onHold) {}

    /** @param Money $exposure what the customer already owes or has ordered, without this order */
    public static function make(Money $limit, Money $exposure, Money $order, bool $onHold): self
    {
        $approved = ! $onHold && ! $exposure->plus($order)->greaterThan($limit);

        return new self($approved ? OrderStatus::Approved : OrderStatus::PendingApproval, $exposure, $limit, $onHold);
    }
}
