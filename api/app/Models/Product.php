<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Domain\Money;
use App\Domain\Pricing\ShownPrice;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $sku
 * @property string $barcode
 * @property string $name
 * @property string $unit
 * @property Money $base_price
 * @property int $reorder_point
 * @property bool $is_active
 */
#[Fillable(['sku', 'barcode', 'name', 'unit', 'base_price', 'reorder_point'])]
class Product extends Model
{
    /** What the current viewer may see (ProductAccess). Not a column. */
    public ?ShownPrice $shown = null;

    /** Filled in for display (ProductAccess::showAvailable): on hand less reserved, in one warehouse. Not a column. */
    public ?int $available = null;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** @return Attribute<string, string> Stored upper case, so lookups match under every collation. */
    protected function sku(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::upper(trim($value)));
    }

    /** @return Attribute<string, string> Stored upper case, so lookups match under every collation. */
    protected function barcode(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::upper(trim($value)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['base_price' => MoneyCast::class, 'reorder_point' => 'integer', 'is_active' => 'boolean'];
    }
}
