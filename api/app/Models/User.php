<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\Permission;
use App\Auth\Role;
use App\Auth\RolePermissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Role, customer and active status are not mass-assignable.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Role $role
 * @property int|null $customer_id
 * @property int|null $warehouse_id
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property-read Customer|null $customer
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function hasPermission(Permission $permission): bool
    {
        return RolePermissions::allows($this->role, $permission);
    }

    /** Active, and (for customer users) the company is active too. */
    public function canAuthenticate(): bool
    {
        return $this->is_active && ($this->customer_id === null || $this->customer?->is_active === true);
    }

    /** @return Attribute<string, string> Stored lower case, so lookups match under every collation. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'customer_id' => 'integer',
            'warehouse_id' => 'integer',
        ];
    }
}
