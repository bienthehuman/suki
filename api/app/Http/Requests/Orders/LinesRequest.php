<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Actions\Orders\OrderLines;
use App\Actions\Stock\StockAccess;
use Illuminate\Foundation\Http\FormRequest;

abstract class LinesRequest extends FormRequest
{
    /** @return array<int, int> productId => qty */
    public function lines(): array
    {
        /** @var list<array{product_id: int|string, qty: int|string}> $lines */
        $lines = $this->validated('lines');
        $byProduct = [];
        foreach ($lines as $line) {
            $byProduct[(int) $line['product_id']] = (int) $line['qty'];
        }

        return $byProduct;
    }

    /** @return array<string, list<string>> */
    protected function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1', 'max:'.OrderLines::MAX],
            'lines.*.product_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX, 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.StockAccess::MAX_QTY],
        ];
    }
}
