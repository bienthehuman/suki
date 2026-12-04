<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Auth\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Creating (POST) or changing (PUT) an account. A buyer's company is set when the account is made, and never changes. */
final class UserRequest extends FormRequest
{
    /** Admins only, before anything in the body is looked at. */
    public function authorize(): bool
    {
        return $this->user()?->can('manage', User::class) === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            // Set by the admin and told to the person; there is no email invitation yet.
            'password' => [$creating ? 'required' : 'sometimes', 'string', 'min:12', 'max:255'],
            'customer_id' => $creating
                ? ['required_if:role,customer', 'prohibited_unless:role,customer', 'integer', Rule::exists('customers', 'id')]
                : ['prohibited'],
            'warehouse_id' => ['required_if:role,warehouse', 'prohibited_unless:role,warehouse', 'nullable', 'integer', Rule::exists('warehouses', 'id')],
            'is_active' => [$creating ? 'prohibited' : 'required', 'boolean'],
        ];
    }

    /** @return array{name: string, email: string, role: Role, warehouse_id: int|null} */
    public function account(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'email' => $this->string('email')->trim()->toString(),
            'role' => $this->enum('role', Role::class) ?? Role::Customer,
            'warehouse_id' => $this->filled('warehouse_id') ? $this->integer('warehouse_id') : null,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'customer_id.required_if' => "Choose the buyer's company.",
            'warehouse_id.required_if' => 'Choose the warehouse they work in.',
            'customer_id.prohibited' => "A buyer's company can't change. Add an account for the other company instead.",
            'password.min' => 'At least 12 characters.',
        ];
    }
}
