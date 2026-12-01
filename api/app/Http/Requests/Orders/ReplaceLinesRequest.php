<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

final class ReplaceLinesRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], ...$this->lineRules()];
    }
}
