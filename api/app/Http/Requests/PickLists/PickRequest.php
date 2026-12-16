<?php

declare(strict_types=1);

namespace App\Http\Requests\PickLists;

use App\Actions\Stock\StockAccess;
use App\Domain\Orders\PickSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PickRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'barcode' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1', 'max:'.StockAccess::MAX_QTY],
            // How the barcode was scanned (S4); camera when left out.
            'source' => ['sometimes', Rule::enum(PickSource::class)],
        ];
    }
}
