<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class LogIn
{
    public function __construct(private readonly VerifyCredentials $verify, private readonly AuditLogger $audit) {}

    public function handle(string $email, string $password): User
    {
        $user = $this->verify->handle($email, $password);

        return DB::transaction(function () use ($user): User {
            $user->forceFill(['last_login_at' => now()])->save();
            $this->audit->record('auth.login', $user, $user);

            return $user;
        }, attempts: 3);
    }
}
