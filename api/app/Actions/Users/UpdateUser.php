<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Actions\Catalog\CatalogWrite;
use App\Auth\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Renames, re-roles, deactivates or reactivates an account, or sets a new password.
 * Deactivating or a new password ends the account's sessions and tokens. One admin
 * always stays active, and nobody locks themselves out.
 */
final class UpdateUser
{
    public function __construct(private readonly RevokeAccess $revoke, private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, role: Role, warehouse_id: int|null, is_active: bool, password: string|null} $data */
    public function handle(int $userId, array $data, User $actor): User
    {
        Gate::forUser($actor)->authorize('manage', User::class);

        return CatalogWrite::run('email', 'Another account has this email.', function () use ($userId, $data, $actor): User {
            // The active admins first, in id order: two admins deactivating each other wait for one another.
            $admins = User::query()->where('role', Role::Admin)->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if (($user->role === Role::Customer) !== ($data['role'] === Role::Customer)) {
                throw ValidationException::withMessages(['role' => $user->role === Role::Customer
                    ? "A buyer's account stays a buyer's. Add a staff account instead."
                    : "A staff account can't become a buyer's. Add the buyer's account instead."]);
            }
            if ($user->id === $actor->id && ! $data['is_active']) {
                throw ValidationException::withMessages(['is_active' => "You can't deactivate your own account."]);
            }
            if ($user->id === $actor->id && $data['role'] !== $user->role) {
                throw ValidationException::withMessages(['role' => "You can't change your own role."]);
            }
            if ($admins->contains($user->id) && ($data['role'] !== Role::Admin || ! $data['is_active']) && $admins->count() <= 1) {
                throw ValidationException::withMessages([$data['is_active'] ? 'role' : 'is_active' => 'At least one admin must stay active.']);
            }

            $before = $user->attributesToArray();
            $wasActive = $user->is_active;
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role'], 'warehouse_id' => $data['warehouse_id'], 'is_active' => $data['is_active']]);
            if ($data['password'] !== null) {
                $user->forceFill(['password' => $data['password']]);
            }
            $user->save();

            if (($wasActive && ! $user->is_active) || $data['password'] !== null) {
                $this->revoke->handle($user);
            }
            $after = $user->attributesToArray();
            $this->audit->record('user.updated', $user, $actor, $before, $data['password'] !== null ? [...$after, 'password' => 'changed'] : $after);

            return $user;
        });
    }
}
