<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do (docs/RBAC.md). */
final class PriceListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::PriceListsManage);
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission(Permission::PriceListsManage);
    }
}
