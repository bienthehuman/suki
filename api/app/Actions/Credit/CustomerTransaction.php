<?php

declare(strict_types=1);

namespace App\Actions\Credit;

use App\Domain\Credit\LockedCustomer;
use App\Models\Customer;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Runs work that depends on a customer's credit exposure, one transaction at a
 * time per customer. The customer lock is the transaction's first statement on
 * purpose: on MySQL and MariaDB the first plain read fixes what later plain reads
 * see, so a read before the lock would hide the order we waited for.
 */
final class CustomerTransaction
{
    /** @param int $outer transactions a caller may already have open: 0, or 1 in tests that roll back */
    public function __construct(private readonly int $outer = 0) {}

    /**
     * @template T
     *
     * @param  Closure(LockedCustomer): T  $work
     * @return T
     */
    public function run(int $customerId, Closure $work): mixed
    {
        if (DB::transactionLevel() > $this->outer) {
            throw new LogicException('CustomerTransaction opens its own transaction, so that locking the customer comes first.');
        }

        return DB::transaction(fn (): mixed => $work(new LockedCustomer(Customer::query()->lockForUpdate()->findOrFail($customerId))), attempts: 3);
    }
}
