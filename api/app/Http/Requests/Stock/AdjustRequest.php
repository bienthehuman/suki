<?php

declare(strict_types=1);

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

final class AdjustRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['warehouse_id' => ['required', 'integer', 'min:1'], 'product_id' => ['required', 'integer', 'min:1'], 'qty' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'], 'reason' => ['required', 'string', 'max:255']];
    }
}
