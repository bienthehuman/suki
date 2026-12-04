<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Actions\Catalog\CatalogWrite;
use App\Domain\Money;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** An admin adds a customer. Their buyers' accounts are added on the users screen. */
final class CreateCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code: string, name: string, credit_limit: int, payment_terms_days: int, sales_rep_id: int|null, price_list_id: int|null, warehouse_id: int|null} $data */
    public function handle(array $data, User $actor): Customer
    {
        Gate::forUser($actor)->authorize('manage', Customer::class);

        return CatalogWrite::run('code', 'Another customer has this code.', function () use ($data, $actor): Customer {
            $customer = new Customer;
            $customer->forceFill([...$data, 'credit_limit' => Money::centavos($data['credit_limit'])])->save();
            $customer->refresh();
            $this->audit->record('customer.created', $customer, $actor, after: $customer->attributesToArray());

            return $customer;
        });
    }
}
