<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Money;
use Illuminate\Foundation\Http\FormRequest;

final class ProductRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50'],
            'barcode' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:20'],
            // In centavos.
            'base_price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'reorder_point' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /** @return array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point: int} */
    public function product(): array
    {
        return [
            'sku' => $this->string('sku')->toString(),
            'barcode' => $this->string('barcode')->toString(),
            'name' => $this->string('name')->toString(),
            'unit' => $this->string('unit')->toString(),
            'base_price' => Money::centavos($this->integer('base_price')),
            'reorder_point' => $this->integer('reorder_point'),
        ];
    }
}
