<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VerifyCredentials
{
    private static ?string $dummyHash = null;

    /** Wrong email, wrong password and inactive accounts all fail the same way. */
    public function handle(string $email, string $password): User
    {
        $user = User::query()->with('customer')->where('email', Str::lower(trim($email)))->first();

        // Hash even when the user is unknown, so timing doesn't reveal which emails exist.
        $hash = $user instanceof User ? $user->password : (self::$dummyHash ??= Hash::make(Str::random(32)));
        $valid = Hash::check($password, $hash);

        if (! $user instanceof User || ! $valid || ! $user->canAuthenticate()) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match an active account.']);
        }

        return $user;
    }
}
