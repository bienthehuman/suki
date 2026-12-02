<?php

declare(strict_types=1);

namespace App\Http\Requests\Stock;

use App\Http\Requests\Orders\LinesRequest;

/** `qty` is what was counted on the shelf, zero included. */
final class CountRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...$this->lineRules(), 'lines.*.qty' => ['required', 'integer', 'min:0', 'max:1000000']];
    }
}
