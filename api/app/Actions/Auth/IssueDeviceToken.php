<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Auth\Permission;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class IssueDeviceToken
{
    public function __construct(private readonly VerifyCredentials $verify, private readonly AuditLogger $audit) {}

    /** One token per device: logging in again on a device replaces its token. */
    public function handle(string $email, string $password, string $deviceName): string
    {
        $user = $this->verify->handle($email, $password);

        if (! $user->hasPermission(Permission::DevicesToken)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($user, $deviceName): string {
            // Serialise per user, so two logins from one device can't leave two tokens.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->tokens()->where('name', $deviceName)->delete();
            $token = $user->createToken($deviceName);
            $user->forceFill(['last_login_at' => now()])->save();
            $this->audit->record('auth.token_issued', $user, $user, after: ['device_name' => $deviceName]);

            return $token->plainTextToken;
        }, attempts: 3);
    }
}
