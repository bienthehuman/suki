<?php

declare(strict_types=1);

namespace App\Http\Requests\Transfers;

use App\Actions\Orders\OrderLines;
use App\Actions\Stock\StockAccess;
use Illuminate\Foundation\Http\FormRequest;

final class ReceiveTransferRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1', 'max:'.OrderLines::MAX],
            'lines.*.product_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX, 'distinct'],
            // What arrived, from 0 to what was shipped.
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:'.StockAccess::MAX_QTY],
            // Required when less arrived than was shipped.
            'lines.*.reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /** @return array{array<int, int>, array<int, string>} productId => qty received, and productId => reason */
    public function received(): array
    {
        /** @var list<array{product_id: int|string, qty: int|string, reason?: string|null}> $lines */
        $lines = $this->validated('lines');
        $received = [];
        $reasons = [];
        foreach ($lines as $line) {
            $received[(int) $line['product_id']] = (int) $line['qty'];
            if (($line['reason'] ?? null) !== null) {
                $reasons[(int) $line['product_id']] = $line['reason'];
            }
        }

        return [$received, $reasons];
    }
}
