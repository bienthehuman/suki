<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Actions\Stock\EnsureStockLevels;
use App\Auth\Permission;
use App\Domain\Money;
use App\Models\Product;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class CreateProduct
{
    public function __construct(private readonly EnsureStockLevels $levels, private readonly AuditLogger $audit) {}

    /** @param array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point?: int} $data */
    public function handle(array $data, User $actor): Product
    {
        if (! $actor->hasPermission(Permission::CatalogManage)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($data, $actor): Product {
            $this->levels->lock();
            $product = Product::query()->create($data)->refresh();
            $this->levels->forProduct($product);
            $this->audit->record('product.created', $product, $actor, after: $product->attributesToArray());

            return $product;
        }, attempts: 3);
    }
}
