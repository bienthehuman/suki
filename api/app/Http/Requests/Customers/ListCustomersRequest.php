<?php

declare(strict_types=1);

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;

final class ListCustomersRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'cursor' => ['sometimes', 'string', 'max:1000'], 'search' => ['sometimes', 'nullable', 'string', 'max:100'], 'on_hold' => ['sometimes', 'boolean']];
    }
}
