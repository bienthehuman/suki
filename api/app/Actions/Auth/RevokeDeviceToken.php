<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

final class RevokeDeviceToken
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $user, PersonalAccessToken $token): void
    {
        DB::transaction(function () use ($user, $token): void {
            $token->delete();
            $this->audit->record('auth.token_revoked', $user, $user, before: ['device_name' => $token->name]);
        }, attempts: 3);
    }
}
