<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Customers\CustomerAccess;
use App\Actions\Orders\HomeWarehouse;
use App\Actions\Pricing\LoadTiers;
use App\Auth\Role;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\ShownPrice;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Which products a user sees, and at what price (docs/RBAC.md, Browse catalog). */
final class ProductAccess
{
    public function __construct(private readonly CustomerAccess $customers, private readonly LoadTiers $tiers, private readonly HomeWarehouse $home) {}

    /** @return Builder<Product> whoever sells or buys sees what is for sale; the rest also what no longer is */
    public function visible(User $actor): Builder
    {
        return in_array($actor->role, [Role::Customer, Role::SalesRep], true) ? Product::query()->where('is_active', true) : Product::query();
    }

    /** Whose prices to show. One the actor can't see looks like one that doesn't exist. */
    public function priceFor(User $actor, ?int $customerId): ?Customer
    {
        $customerId ??= $actor->customer_id; // a buyer's own company

        if ($customerId === null) {
            return null;
        }

        return $this->customers->visible($actor)->find($customerId)
            ?? throw ValidationException::withMessages(['customer_id' => 'Choose one of your customers.']);
    }

    /**
     * Fills in what the actor may see. Warehouse staff get no price at all.
     *
     * @param  Collection<int, Product>  $products
     */
    public function showPrices(User $actor, Collection $products, ?Customer $customer): void
    {
        if ($actor->role === Role::Warehouse) {
            return;
        }

        $tiers = $customer === null ? [] : $this->tiers->handle($customer, array_values($products->map(fn (Product $p): int => $p->id)->all()));

        foreach ($products as $product) {
            $own = $tiers[$product->id] ?? [];
            $product->shown = new ShownPrice(PriceResolver::unitPrice($product->base_price, $own, 1), $own);
        }
    }

    /**
     * Whose stock to count as available (D21). A buyer sees their order's warehouse, which
     * is their company's home; warehouse staff their own; other staff the one they ask
     * for, or the customer's home. Null when none applies.
     */
    public function availableIn(User $actor, ?int $warehouseId, ?Customer $customer): ?Warehouse
    {
        $own = match ($actor->role) {
            Role::Customer => $customer,
            Role::Warehouse => $actor->warehouse_id,
            default => false,
        };

        if ($own !== false) {
            $warehouse = $own instanceof Customer ? $this->home->for($own) : ($own === null ? null : Warehouse::query()->find($own));

            return $warehouseId === null || $warehouseId === $warehouse?->id ? $warehouse
                : throw ValidationException::withMessages(['warehouse_id' => 'You see the stock of your own warehouse.']);
        }

        if ($warehouseId !== null) {
            return Warehouse::query()->find($warehouseId) ?? throw ValidationException::withMessages(['warehouse_id' => 'No such warehouse.']);
        }

        return $customer === null ? null : $this->home->for($customer);
    }

    /**
     * Fills in what can be ordered now: on hand less reserved, in one warehouse.
     *
     * @param  Collection<int, Product>  $products
     */
    public function showAvailable(Collection $products, ?Warehouse $warehouse): void
    {
        if ($warehouse === null || $products->isEmpty()) {
            return;
        }

        $available = DB::table('stock_levels')->where('warehouse_id', $warehouse->id)->whereIn('product_id', $products->map(fn (Product $p): int => $p->id)->all())
            ->get(['product_id', 'on_hand', 'reserved'])->mapWithKeys(fn (object $row): array => [(int) $row->product_id => (int) $row->on_hand - (int) $row->reserved]);

        foreach ($products as $product) {
            $product->available = $available->get($product->id, 0);
        }
    }
}
