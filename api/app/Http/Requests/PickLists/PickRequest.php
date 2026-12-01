<?php

declare(strict_types=1);

namespace App\Http\Requests\PickLists;

use App\Actions\Stock\StockAccess;
use Illuminate\Foundation\Http\FormRequest;

final class PickRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'barcode' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1', 'max:'.StockAccess::MAX_QTY],
        ];
    }
}
