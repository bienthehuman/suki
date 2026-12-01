<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do to a pick list it can see (PickListAccess). */
final class PickListPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->work($user) || $this->assign($user);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Claim, pick and unpick. Only the assigned picker gets past the action itself. */
    public function work(User $user): bool
    {
        return $user->hasPermission(Permission::PickListsWork);
    }

    public function assign(User $user): bool
    {
        return $user->hasPermission(Permission::PickListsAssign);
    }
}
