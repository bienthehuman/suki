<?php

declare(strict_types=1);

namespace App\Http\Requests\Transfers;

use App\Http\Requests\Orders\LinesRequest;

final class CreateTransferRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['from_warehouse_id' => ['required', 'integer', 'min:1'], 'to_warehouse_id' => ['required', 'integer', 'min:1'], ...$this->lineRules()];
    }
}
