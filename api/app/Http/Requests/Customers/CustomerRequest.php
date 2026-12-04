<?php

declare(strict_types=1);

namespace App\Http\Requests\Customers;

use App\Auth\Role;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding (POST) or changing (PUT) a customer. Holds have their own endpoints. */
final class CustomerRequest extends FormRequest
{
    /** Adding is for admins, refused before the body is looked at. A change looks the customer up first, so one out of scope is a 404. */
    public function authorize(): bool
    {
        return ! $this->isMethod('POST') || $this->user()?->can('manage', Customer::class) === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
            'name' => ['required', 'string', 'max:255'],
            // Centavos.
            'credit_limit' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'sales_rep_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('role', Role::SalesRep->value)->where('is_active', true)],
            'price_list_id' => ['sometimes', 'nullable', 'integer', Rule::exists('price_lists', 'id')],
            'warehouse_id' => ['sometimes', 'nullable', 'integer', Rule::exists('warehouses', 'id')],
            'is_active' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /** @return array{code: string, name: string, credit_limit: int, payment_terms_days: int, sales_rep_id: int|null, price_list_id: int|null, warehouse_id: int|null} */
    public function customer(): array
    {
        $id = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;

        return [
            'code' => $this->string('code')->trim()->toString(),
            'name' => $this->string('name')->trim()->toString(),
            'credit_limit' => $this->integer('credit_limit'),
            'payment_terms_days' => $this->integer('payment_terms_days'),
            'sales_rep_id' => $id('sales_rep_id'),
            'price_list_id' => $id('price_list_id'),
            'warehouse_id' => $id('warehouse_id'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sales_rep_id.exists' => 'Choose an active sales rep.',
            'code.regex' => 'Letters, digits and dashes only.',
        ];
    }
}
