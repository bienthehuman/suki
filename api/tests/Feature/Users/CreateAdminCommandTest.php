<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('creates the first admin, asking for the password, and records it in the audit log', function () {
    $this->artisan('users:create-admin', ['email' => 'owner@example.com', '--name' => 'Ana Reyes'])
        ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
        ->expectsQuestion('The same password again', 'correct horse battery')
        ->expectsOutputToContain('owner@example.com can now sign in as an admin.')
        ->assertSuccessful();

    $user = User::query()->where('email', 'owner@example.com')->sole();
    expect($user->role)->toBe(Role::Admin)
        ->and($user->name)->toBe('Ana Reyes')
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('correct horse battery', $user->password))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'user.created')->where('subject_id', $user->id)->whereNull('actor_id')->exists())->toBeTrue();
});

it('refuses a short or mismatched password, or an email already in use, and creates nothing', function (string $email, string $password, string $again, string $message) {
    User::factory()->create(['email' => 'taken@example.com']);
    $before = User::query()->count();

    $this->artisan('users:create-admin', ['email' => $email])
        ->expectsQuestion('Password (at least 12 characters)', $password)
        ->expectsQuestion('The same password again', $again)
        ->expectsOutputToContain($message)
        ->assertFailed();
    expect(User::query()->count())->toBe($before);
})->with([
    'short' => ['new@example.com', 'too-short', 'too-short', 'at least 12 characters'],
    'mismatch' => ['new@example.com', 'correct horse battery', 'correct horse battle', "The passwords don't match."],
    'taken' => ['taken@example.com', 'correct horse battery', 'correct horse battery', 'Another account has this email.'],
    'not an email' => ['not-an-email', 'correct horse battery', 'correct horse battery', 'must be a valid email'],
]);
