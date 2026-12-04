<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Money;
use Database\Factories\PriceListItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $price_list_id
 * @property int $product_id
 * @property int $min_qty
 * @property Money $unit_price
 * @property-read Product $product
 */
#[Fillable(['price_list_id', 'product_id', 'min_qty', 'unit_price'])]
class PriceListItem extends Model
{
    /** @use HasFactory<PriceListItemFactory> */
    use HasFactory;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price_list_id' => 'integer', 'product_id' => 'integer', 'unit_price' => MoneyCast::class, 'min_qty' => 'integer'];
    }
}
