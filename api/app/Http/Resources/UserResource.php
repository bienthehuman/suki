<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Auth\Permission;
use App\Auth\RolePermissions;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'customer_id' => $this->customer_id,
            // Warehouse staff's own warehouse; null for everyone else.
            'warehouse_id' => $this->warehouse_id,
            /** @var list<Permission> */
            'permissions' => RolePermissions::for($this->role),
        ];
    }
}
