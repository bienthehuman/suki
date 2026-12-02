<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

final class ListProductsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'cursor' => ['sometimes', 'string', 'max:1000'], 'search' => ['sometimes', 'nullable', 'string', 'max:100'], 'customer_id' => ['sometimes', 'integer', 'min:1'], 'warehouse_id' => ['sometimes', 'integer', 'min:1']];
    }
}
