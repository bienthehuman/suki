<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Auth\Role;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * While a customer user is logged in, every query on these models is limited to
 * their company. The safety net under the access classes: a query that forgot
 * them still can't show one customer another's data. Commands and jobs have no
 * logged-in user, so they are not limited.
 *
 * @implements Scope<Model>
 */
final class OwnCompany implements Scope
{
    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        // hasUser, not user: looking the user up here would query inside a query.
        $user = Auth::hasUser() ? Auth::user() : null;

        if (! $user instanceof User || $user->role !== Role::Customer) {
            return;
        }

        match (true) {
            $model instanceof Invoice => $builder->whereIn($model->qualifyColumn('order_id'), Order::query()->select('id')),
            $model instanceof Order => $builder->where($model->qualifyColumn('customer_id'), $user->customer_id),
            default => $builder->where($model->getQualifiedKeyName(), $user->customer_id),
        };
    }
}
