<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Auth\Permission;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class DeactivateUser
{
    public function __construct(private readonly RevokeAccess $revoke, private readonly AuditLogger $audit) {}

    public function handle(User $user, User $actor): void
    {
        if (! $actor->hasPermission(Permission::UsersManage)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($user, $actor): void {
            $user->forceFill(['is_active' => false])->save();
            $this->revoke->handle($user);
            $this->audit->record('user.deactivated', $user, $actor, ['is_active' => true], ['is_active' => false]);
        }, attempts: 3);
    }
}
