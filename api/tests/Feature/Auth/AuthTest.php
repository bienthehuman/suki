<?php

declare(strict_types=1);

use App\Actions\Customers\DeactivateCustomer;
use App\Actions\Users\DeactivateUser;
use App\Auth\Permission;
use App\Auth\Role;
use App\Auth\RolePermissions;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\DemoCustomerSeeder;
use Database\Seeders\DemoHistorySeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

const ORIGIN = ['Origin' => 'http://localhost:8280'];

beforeEach(fn () => config(['sanctum.stateful' => ['localhost:8280'], 'session.driver' => 'database']));

function deviceToken($test, User $user, string $device = 'scanner-1'): string
{
    return $test->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'password', 'device_name' => $device])
        ->assertCreated()->json('token');
}

/** Like a new request from a client: forget the user the guards cached. */
function meWith($test, string $token)
{
    app('auth')->forgetGuards();

    return $test->withToken($token)->getJson('/api/v1/me');
}

it('logs in each seeded role and reports its permissions', function (Role $role) {
    app()->detectEnvironment(fn () => 'local');
    config(['app.demo_password' => 'demo-test-pass']);
    (new DemoUserSeeder)->run();
    (new DemoUserSeeder)->run(); // repeatable
    app()->detectEnvironment(fn () => 'testing');

    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', ['email' => strtoupper($role->value).'@SUKI.test', 'password' => 'demo-test-pass'])
        ->assertOk()
        ->assertJsonPath('data.role', $role->value)
        ->assertJsonPath('data.permissions', array_column(RolePermissions::for($role), 'value'))
        ->assertJsonMissingPath('data.password');

    $this->withHeaders(ORIGIN)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.role', $role->value);
    expect(DB::table('audit_logs')->where('action', 'auth.login')->count())->toBe(1);
})->with(Role::cases());

it('refuses to seed demo users in production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.demo_password' => 'x']);

    foreach ([DatabaseSeeder::class, DemoUserSeeder::class, DemoCatalogSeeder::class, DemoCustomerSeeder::class, DemoHistorySeeder::class] as $seeder) {
        expect(fn () => app($seeder)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'Demo data is only seeded');
    }
    expect(User::query()->count())->toBe(0);
});

it('fails the same way for a wrong password, an unknown email and an inactive account', function () {
    $user = User::factory()->create();
    $inactive = User::factory()->create(['is_active' => false]);
    $details = [];

    foreach ([[$user->email, 'wrong'], ['nobody@suki.test', 'password'], [$inactive->email, 'password']] as [$email, $password]) {
        $details[] = $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', compact('email', 'password'))->assertStatus(422)->json();
    }

    expect($details[1])->toBe($details[0])->and($details[2])->toBe($details[0]);
    $this->assertGuest('web');
});

it('rejects a stale CSRF token on a cookie login', function () {
    $user = User::factory()->create();
    app()->detectEnvironment(fn () => 'production'); // CSRF checks are skipped in the testing environment

    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(419)->assertJsonPath('title', 'Session expired');
});

it('refuses cookie login from an origin that is not the web app', function () {
    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], ['Origin' => 'https://evil.example'])->assertStatus(400);
});

it('logs out and ends the session', function () {
    $user = User::factory()->create();
    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();
    $this->withHeaders(ORIGIN)->getJson('/api/v1/me')->assertUnauthorized();
});

it('requires a login, even without an Accept header', function () {
    $this->get('/api/v1/me')->assertUnauthorized()->assertHeader('Content-Type', 'application/problem+json');
});

it('limits login and token minting together to 5 a minute per email', function () {
    $body = ['email' => 'a@suki.test', 'password' => 'x', 'device_name' => 'd'];
    foreach (range(1, 5) as $i) {
        $this->postJson($i % 2 ? '/api/v1/auth/tokens' : '/api/v1/auth/login', $body, ORIGIN)->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/tokens', [...$body, 'email' => ' A@suki.TEST '])->assertStatus(429);
    $this->postJson('/api/v1/auth/tokens', [...$body, 'email' => 'b@suki.test'])->assertStatus(422);
    $this->postJson('/api/v1/auth/tokens', [...$body, 'email' => ['array']])->assertStatus(422);
});

it('mints device tokens only for warehouse users', function (Role $role) {
    $user = User::factory()->role($role)->create();
    $this->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'password', 'device_name' => 'd'])
        ->assertStatus($role === Role::Warehouse ? 201 : 403);
})->with(Role::cases());

it('keeps one token per device and revokes only the current one', function () {
    $user = User::factory()->role(Role::Warehouse)->create();
    $old = deviceToken($this, $user);
    $new = deviceToken($this, $user);
    $other = deviceToken($this, $user, 'scanner-2');

    meWith($this, $old)->assertUnauthorized();
    meWith($this, $new)->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($new)->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
    meWith($this, $new)->assertUnauthorized();
    meWith($this, $other)->assertOk();

    expect(DB::table('audit_logs')->pluck('after')->implode(''))->not->toContain($new);
});

it('expires a device token 12 hours after it was issued, however much it is used', function () {
    $this->freezeTime();
    $user = User::factory()->role(Role::Warehouse)->create();
    $response = $this->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'password', 'device_name' => 'scanner-1'])
        ->assertCreated();

    expect($response->json('expires_at'))->toBe(now()->addHours(12)->toIso8601ZuluString());
    $token = $response->json('token');

    foreach (range(1, 11) as $hour) {
        $this->travel(1)->hours();
        meWith($this, $token)->assertOk();
    }
    $this->travel(59)->minutes();
    meWith($this, $token)->assertOk();
    $this->travel(2)->minutes();
    meWith($this, $token)->assertUnauthorized();
});

it('expires a token with no expires_at by its age too', function () {
    $user = User::factory()->role(Role::Warehouse)->create();
    $token = $user->createToken('legacy')->plainTextToken;

    meWith($this, $token)->assertOk();
    $this->travel(721)->minutes();
    meWith($this, $token)->assertUnauthorized();
});

it('ends sessions and tokens when a user is deactivated, with an audit row', function () {
    $admin = User::factory()->create();
    $user = User::factory()->role(Role::Warehouse)->create();
    $token = deviceToken($this, $user);
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 1]);

    app(DeactivateUser::class)->handle($user, $admin);

    meWith($this, $token)->assertUnauthorized();
    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'user.deactivated')->value('actor_id'))->toEqual($admin->id);
});

it('rejects a live token of an inactive user even if revocation was missed', function () {
    $user = User::factory()->role(Role::Warehouse)->create();
    $token = deviceToken($this, $user);
    User::query()->whereKey($user->id)->update(['is_active' => false]);

    meWith($this, $token)->assertUnauthorized();
});

it('locks out users of a deactivated customer', function () {
    $user = User::factory()->role(Role::Customer)->create();
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 1]);
    app(DeactivateCustomer::class)->handle($user->customer, User::factory()->create());

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(422);
});

it('lets only admins deactivate, and changes nothing otherwise', function () {
    $user = User::factory()->create();
    $manager = User::factory()->role(Role::SalesManager)->create();

    expect(fn () => app(DeactivateUser::class)->handle($user, $manager))->toThrow(AuthorizationException::class)
        ->and($user->refresh()->is_active)->toBeTrue();
});

it('exposes every permission as a gate', function () {
    $rep = User::factory()->role(Role::SalesRep)->create();

    foreach (Permission::cases() as $permission) {
        expect(Gate::forUser($rep)->allows($permission->value))->toBe(RolePermissions::allows(Role::SalesRep, $permission));
    }
});

it('does not let a request mass-assign role or customer', function () {
    $user = User::factory()->role(Role::Warehouse)->create();
    $user->fill(['role' => 'admin', 'customer_id' => 1, 'is_active' => false]);
    expect($user->role)->toBe(Role::Warehouse)->and($user->is_active)->toBeTrue();
});

it('enforces role and customer rules in the database', function (string $table, array $values) {
    $user = User::factory()->role(Role::Customer)->create();
    $id = $table === 'users' ? $user->id : $user->customer_id;

    expect(fn () => DB::transaction(fn () => DB::table($table)->where('id', $id)->update($values)))->toThrow(QueryException::class, '_check');
})->with([
    'unknown role' => ['users', ['role' => 'root', 'customer_id' => null]],
    'customer without a company' => ['users', ['customer_id' => null]],
    'staff with a company' => ['users', ['role' => 'admin']],
    'negative credit limit' => ['customers', ['credit_limit' => -1]],
    'negative payment terms' => ['customers', ['payment_terms_days' => -1]],
]);

it('stores an unreadable or oversized user agent safely', function (string $agent) {
    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], [...ORIGIN, 'User-Agent' => $agent])->assertOk();
    expect(strlen((string) DB::table('audit_logs')->value('user_agent')))->toBeLessThanOrEqual(500);
})->with(['short' => "bad\xB1", 'long' => str_repeat('x', 900)]);

it('has no device token to revoke on a cookie session', function () {
    $user = User::factory()->create();
    $this->withHeaders(ORIGIN)->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    $this->withHeaders(ORIGIN)->deleteJson('/api/v1/auth/tokens/current')->assertStatus(400);
});
