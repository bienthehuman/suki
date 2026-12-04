<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do to a return it can see (D14). Which ones it can see is ReturnAccess's job, and comes first. */
final class OrderReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ReturnsRecord) || $user->hasPermission(Permission::ReturnsApprove);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function record(User $user): bool
    {
        return $user->hasPermission(Permission::ReturnsRecord);
    }

    /** Approve or reject. */
    public function decide(User $user): bool
    {
        return $user->hasPermission(Permission::ReturnsApprove);
    }
}
