<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Auth\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * The first admin of a new deployment (DEPLOY.md), or a way back in when no admin can sign in.
 * Everyone else is added by an admin on the Users screen. Asks for the password, so it never
 * lands in shell history.
 */
#[Signature('users:create-admin {email : Their sign-in email} {--name=Administrator : Their name}')]
#[Description('Create an admin account, asking for its password')]
final class CreateAdmin extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $data = ['email' => trim((string) $this->argument('email')), 'name' => trim((string) $this->option('name'))];
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('The same password again');
        $data['password'] = is_string($password) ? $password : '';

        $validator = Validator::make([...$data, 'password_confirmation' => is_string($confirmation) ? $confirmation : ''], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ], ['email.unique' => 'Another account has this email.', 'password.confirmed' => "The passwords don't match."]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([...$data, 'role' => Role::Admin, 'is_active' => true])->save();
        $audit->record('user.created', $user, null, after: $user->refresh()->attributesToArray());
        $this->components->info("{$user->email} can now sign in as an admin.");

        return self::SUCCESS;
    }
}
