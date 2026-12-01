<?php

declare(strict_types=1);

namespace App\Policies;

use App\Auth\Permission;
use App\Models\User;

/** What a role may do to an invoice it can see (InvoiceAccess). */
final class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::InvoicesView);
    }

    public function view(User $user): bool
    {
        return $user->hasPermission(Permission::InvoicesView);
    }

    public function markPaid(User $user): bool
    {
        return $user->hasPermission(Permission::InvoicesMarkPaid);
    }

    public function unmarkPaid(User $user): bool
    {
        return $user->hasPermission(Permission::InvoicesUnmarkPaid);
    }

    public function void(User $user): bool
    {
        return $user->hasPermission(Permission::InvoicesVoid);
    }
}
