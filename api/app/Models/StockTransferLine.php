<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_transfer_id
 * @property int $product_id
 * @property int $qty shipped, or to be shipped
 * @property int|null $qty_received null until received
 * @property string|null $lost_reason set exactly when less arrived than was shipped
 * @property-read Product $product
 */
#[Fillable(['stock_transfer_id', 'product_id', 'qty'])]
class StockTransferLine extends Model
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
        return ['stock_transfer_id' => 'integer', 'product_id' => 'integer', 'qty' => 'integer', 'qty_received' => 'integer'];
    }
}
