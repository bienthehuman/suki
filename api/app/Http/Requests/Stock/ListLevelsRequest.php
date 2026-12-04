<?php

declare(strict_types=1);

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

final class ListLevelsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'cursor' => ['sometimes', 'string', 'max:1000'], 'search' => ['sometimes', 'nullable', 'string', 'max:100'], 'below_reorder' => ['sometimes', 'boolean'], 'product_id' => ['sometimes', 'integer', 'min:1']];
    }
}
