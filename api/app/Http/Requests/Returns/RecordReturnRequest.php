<?php

declare(strict_types=1);

namespace App\Http\Requests\Returns;

use App\Http\Requests\Orders\LinesRequest;

final class RecordReturnRequest extends LinesRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255'], ...$this->lineRules()];
    }
}
