<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

final class AddItemRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['product_id' => ['required', 'integer', 'min:1'], 'min_qty' => ['required', 'integer', 'min:1', 'max:1000000'], 'unit_price' => ['required', 'integer', 'min:0', 'max:1000000000']];
    }
}
