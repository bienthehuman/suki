<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Actions\Catalog\CatalogWrite;
use App\Auth\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** An admin adds an account with a password they pass on. A buyer belongs to one company for good. */
final class CreateUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, role: Role, warehouse_id: int|null, customer_id: int|null, password: string} $data */
    public function handle(array $data, User $actor): User
    {
        Gate::forUser($actor)->authorize('manage', User::class);

        return CatalogWrite::run('email', 'Another account has this email.', function () use ($data, $actor): User {
            $user = new User;
            $user->forceFill([...$data, 'is_active' => true])->save();
            $this->audit->record('user.created', $user, $actor, after: $user->refresh()->attributesToArray());

            return $user;
        });
    }
}
