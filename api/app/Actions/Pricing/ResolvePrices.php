<?php

declare(strict_types=1);

namespace App\Actions\Pricing;

use App\Domain\Money;
use App\Domain\Pricing\PriceResolver;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

/** A customer's unit prices, from their price list if it is active, else the base price. */
final class ResolvePrices
{
    public function __construct(private readonly LoadTiers $tiers) {}

    /**
     * @param  array<int, int>  $lines  productId => qty
     * @return array<int, Money> productId => unit price
     */
    public function handle(Customer $customer, array $lines): array
    {
        $tiers = $this->tiers->handle($customer, array_keys($lines));
        $prices = [];

        // Chunked: SQL Server takes at most 2,100 parameters.
        foreach (array_chunk(array_keys($lines), 500) as $ids) {
            $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($ids as $id) {
                $product = $products->get($id) ?? throw ValidationException::withMessages(['lines' => "Product {$id} does not exist."]);
                $prices[$id] = PriceResolver::unitPrice($product->base_price, $tiers[$id] ?? [], $lines[$id]);
            }
        }

        return $prices;
    }
}
