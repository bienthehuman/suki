<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Actions\Users\RevokeAccess;
use App\Auth\Permission;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class DeactivateCustomer
{
    public function __construct(private readonly RevokeAccess $revoke, private readonly AuditLogger $audit) {}

    public function handle(Customer $customer, User $actor): void
    {
        if (! $actor->hasPermission(Permission::CustomersManage)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($customer, $actor): void {
            $customer->forceFill(['is_active' => false])->save();
            User::query()->where('customer_id', $customer->id)->get()->each(fn (User $user) => $this->revoke->handle($user));
            $this->audit->record('customer.deactivated', $customer, $actor, ['is_active' => true], ['is_active' => false]);
        }, attempts: 3);
    }
}
