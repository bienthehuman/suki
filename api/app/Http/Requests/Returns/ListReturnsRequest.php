<?php

declare(strict_types=1);

namespace App\Http\Requests\Returns;

use App\Domain\Returns\ReturnStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListReturnsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'cursor' => ['sometimes', 'string', 'max:1000'], 'status' => ['sometimes', Rule::enum(ReturnStatus::class)]];
    }
}
