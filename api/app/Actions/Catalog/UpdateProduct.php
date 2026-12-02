<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Domain\Money;
use App\Models\Product;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Orders already submitted keep their prices. Deactivating stops new sales and receipts; stock and open orders stay. */
final class UpdateProduct
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point: int, is_active: bool} $data */
    public function handle(int $productId, array $data, User $actor): Product
    {
        Gate::forUser($actor)->authorize('update', Product::class);

        return CatalogWrite::run('sku', 'Another product has this SKU or barcode.', function () use ($productId, $data, $actor): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);
            $before = $product->attributesToArray();
            $product->forceFill($data)->save();
            $this->audit->record('product.updated', $product, $actor, $before, $product->attributesToArray());

            return $product;
        });
    }
}
