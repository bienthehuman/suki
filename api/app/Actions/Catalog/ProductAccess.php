<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Customers\CustomerAccess;
use App\Actions\Pricing\LoadTiers;
use App\Auth\Role;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\ShownPrice;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Which products a user sees, and at what price (docs/RBAC.md, Browse catalog). */
final class ProductAccess
{
    public function __construct(private readonly CustomerAccess $customers, private readonly LoadTiers $tiers) {}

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
}
