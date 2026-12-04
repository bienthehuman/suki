<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_return_id
 * @property int $product_id
 * @property int $qty
 * @property-read Product $product
 */
#[Fillable(['order_return_id', 'product_id', 'qty'])]
class OrderReturnLine extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_return_id' => 'integer', 'product_id' => 'integer', 'qty' => 'integer'];
    }
}
