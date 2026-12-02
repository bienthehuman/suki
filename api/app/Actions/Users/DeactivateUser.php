<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DeactivateUser
{
    public function __construct(private readonly RevokeAccess $revoke, private readonly AuditLogger $audit) {}

    public function handle(User $user, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', User::class);

        DB::transaction(function () use ($user, $actor): void {
            $user->forceFill(['is_active' => false])->save();
            $this->revoke->handle($user);
            $this->audit->record('user.deactivated', $user, $actor, ['is_active' => true], ['is_active' => false]);
        }, attempts: 3);
    }
}
