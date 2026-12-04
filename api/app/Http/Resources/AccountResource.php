<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as an admin manages them. `/me` is UserResource.
 *
 * @mixin User
 */
final class AccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            // A buyer's company; null for staff.
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer?->name,
            // Warehouse staff's warehouse; null for everyone else.
            'warehouse_id' => $this->warehouse_id,
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601ZuluString(),
        ];
    }
}
