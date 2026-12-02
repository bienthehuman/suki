<?php

declare(strict_types=1);

namespace App\Http\Requests\Stock;

use App\Http\Requests\Orders\LinesRequest;

final class ReceiveRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->lineRules();
    }
}
