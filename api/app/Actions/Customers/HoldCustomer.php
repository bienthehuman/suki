<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Actions\Credit\CustomerTransaction;
use App\Actions\Stock\StockAccess;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Orders\InvalidTransition;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** From now on every order of theirs waits for a manager. Orders already submitted are left alone. */
final class HoldCustomer
{
    public function __construct(
        private readonly CustomerAccess $access,
        private readonly StockAccess $rules,
        private readonly CustomerTransaction $transaction,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(int $customerId, string $reason, User $actor): Customer
    {
        $seen = $this->access->find($actor, $customerId, 'hold');
        $reason = $this->rules->reason($reason);

        return $this->transaction->run($seen->id, function (LockedCustomer $locked) use ($reason, $actor): Customer {
            $customer = $locked->customer;

            if ($customer->is_on_hold) {
                throw new InvalidTransition('This customer is already on hold.', ['on_hold' => true]);
            }

            $customer->forceFill(['is_on_hold' => true, 'hold_reason' => $reason])->save();
            $this->audit->record('customer.held', $customer, $actor, ['is_on_hold' => false], ['is_on_hold' => true, 'reason' => $reason]);

            return $customer;
        });
    }
}
