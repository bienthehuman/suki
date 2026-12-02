<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Auth\Role;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Who may touch which customer. Scope first: one outside it looks missing. */
final class CustomerAccess
{
    /** @param string $ability a method of CustomerPolicy */
    public function find(User $actor, int $customerId, string $ability): Customer
    {
        $customer = $this->visible($actor)->findOrFail($customerId);
        Gate::forUser($actor)->authorize($ability, $customer);

        return $customer;
    }

    /** @return Builder<Customer> */
    public function visible(User $actor): Builder
    {
        return match ($actor->role) {
            Role::Admin, Role::SalesManager => Customer::query(),
            Role::SalesRep => Customer::query()->where('sales_rep_id', $actor->id),
            Role::Customer => Customer::query()->whereKey($actor->customer_id),
            Role::Warehouse => Customer::query()->whereRaw('1 = 0'),
        };
    }
}
