<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Stock\EnsureStockLevels;
use App\Domain\Money;
use App\Models\Product;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

final class CreateProduct
{
    public function __construct(private readonly EnsureStockLevels $levels, private readonly AuditLogger $audit) {}

    /** @param array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point?: int} $data */
    public function handle(array $data, User $actor): Product
    {
        Gate::forUser($actor)->authorize('create', Product::class);

        return CatalogWrite::run('sku', 'Another product has this SKU or barcode.', function () use ($data, $actor): Product {
            $this->levels->lock();
            $product = Product::query()->create($data)->refresh();
            $this->levels->forProduct($product);
            $this->audit->record('product.created', $product, $actor, after: $product->attributesToArray());

            return $product;
        });
    }
}
