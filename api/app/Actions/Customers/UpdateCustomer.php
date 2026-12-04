<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Actions\Credit\CustomerTransaction;
use App\Actions\Users\RevokeAccess;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Changes a customer's details, credit limit, rep, price list, home warehouse or
 * active status. It holds the customer's credit lock, so a submit checks against
 * one limit or the other, never a mix. Deactivating signs their buyers out.
 * Orders already submitted keep their prices and warehouse.
 */
final class UpdateCustomer
{
    public function __construct(
        private readonly CustomerAccess $access,
        private readonly CustomerTransaction $transaction,
        private readonly RevokeAccess $revoke,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{code: string, name: string, credit_limit: int, payment_terms_days: int, sales_rep_id: int|null, price_list_id: int|null, warehouse_id: int|null, is_active: bool} $data */
    public function handle(int $customerId, array $data, User $actor): Customer
    {
        $seen = $this->access->find($actor, $customerId, 'manage');

        try {
            return $this->transaction->run($seen->id, function (LockedCustomer $locked) use ($data, $actor): Customer {
                $customer = $locked->customer;
                $before = $customer->attributesToArray();
                $wasActive = $customer->is_active;
                $customer->forceFill([...$data, 'credit_limit' => Money::centavos($data['credit_limit'])])->save();

                if ($wasActive && ! $customer->is_active) {
                    User::query()->where('customer_id', $customer->id)->get()->each(fn (User $user) => $this->revoke->handle($user));
                }
                $this->audit->record('customer.updated', $customer, $actor, $before, $customer->attributesToArray());

                return $customer;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Another customer has this code.']);
        }
    }
}
