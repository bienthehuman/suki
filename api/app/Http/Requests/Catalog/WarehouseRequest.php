<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

final class WarehouseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /** @return array{code: string, name: string} */
    public function warehouse(): array
    {
        return ['code' => $this->string('code')->trim()->toString(), 'name' => $this->string('name')->trim()->toString()];
    }
}
