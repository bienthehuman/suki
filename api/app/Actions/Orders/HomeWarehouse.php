<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Models\Customer;
use App\Models\Warehouse;

/** Where a customer's new orders go: their home warehouse, or the first active one while it has none or it is inactive. */
final class HomeWarehouse
{
    public function for(Customer $customer): Warehouse
    {
        $home = $customer->warehouse_id === null ? null : Warehouse::query()->whereKey($customer->warehouse_id)->where('is_active', true)->first();

        return $home ?? Warehouse::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
