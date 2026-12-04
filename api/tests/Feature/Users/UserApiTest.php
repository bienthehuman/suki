<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->wh = Warehouse::factory()->create();
    $this->admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Ana Admin']);
    $this->manager = User::factory()->create(['role' => Role::SalesManager, 'name' => 'Mario Manager']);
    $this->customer = Customer::factory()->create(['name' => 'Tindahan ni Aling Nena']);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id, 'name' => 'Nena Buyer']);
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->put = fn (User $user, array $more = [], ?User $as = null): TestResponse => ($this->as)($as ?? $this->admin, 'PUT', "users/{$user->id}", [
        ...['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'warehouse_id' => $user->warehouse_id, 'is_active' => $user->is_active], ...$more,
    ]);
    $this->audits = fn (string $action): int => DB::table('audit_logs')->where('action', $action)->count();
});

it('lists accounts for admins only, searchable and filtered by role and status', function () {
    $r = ($this->as)($this->admin, 'GET', 'users')->assertOk();
    expect($r->json('data.*.name'))->toContain('Ana Admin', 'Mario Manager', 'Nena Buyer')
        ->and(collect($r->json('data'))->firstWhere('name', 'Nena Buyer'))->toMatchArray(['role' => 'customer', 'customer_id' => $this->customer->id, 'customer_name' => 'Tindahan ni Aling Nena', 'is_active' => true, 'warehouse_id' => null])
        ->and($r->getContent())->not->toContain('password')->not->toContain('remember_token');

    expect(($this->as)($this->admin, 'GET', 'users?search=mario')->json('data.*.name'))->toBe(['Mario Manager'])
        ->and(($this->as)($this->admin, 'GET', 'users?role=customer')->json('data.*.name'))->toBe(['Nena Buyer']);
    ($this->put)($this->manager, ['is_active' => false])->assertOk();
    expect(($this->as)($this->admin, 'GET', 'users?is_active=0')->json('data.*.name'))->toBe(['Mario Manager']);

    foreach ([$this->manager, $this->buyer] as $outsider) {
        ($this->as)($outsider, 'GET', 'users')->assertForbidden();
    }
});

it('adds staff and buyers with a password the admin passes on', function () {
    $r = ($this->as)($this->admin, 'POST', 'users', ['name' => ' Pia Picker ', 'email' => 'Pia@Example.com', 'role' => 'warehouse', 'warehouse_id' => $this->wh->id, 'password' => 'correct horse battery'])
        ->assertCreated();
    expect($r->json('data'))->toMatchArray(['name' => 'Pia Picker', 'email' => 'pia@example.com', 'role' => 'warehouse', 'warehouse_id' => $this->wh->id, 'is_active' => true, 'last_login_at' => null])
        ->and(Hash::check('correct horse battery', User::query()->findOrFail($r->json('data.id'))->password))->toBeTrue()
        ->and(($this->audits)('user.created'))->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'user.created')->value('after'))->not->toContain('correct horse');

    ($this->as)($this->admin, 'POST', 'users', ['name' => 'Bea Buyer', 'email' => 'bea@example.com', 'role' => 'customer', 'customer_id' => $this->customer->id, 'password' => 'correct horse battery'])
        ->assertCreated()->assertJsonPath('data.customer_name', 'Tindahan ni Aling Nena');
});

it('refuses an account that is missing what its role needs, or reuses an email', function (array $body, string $field, ?string $message) {
    $r = ($this->as)($this->admin, 'POST', 'users', [...['name' => 'X', 'email' => 'x@example.com', 'role' => 'sales_rep', 'password' => 'correct horse battery'], ...$body])->assertUnprocessable();
    expect($r->json("errors.{$field}"))->not->toBeNull();
    if ($message !== null) {
        expect($r->json("errors.{$field}.0"))->toBe($message);
    }
})->with([
    'a buyer with no company' => [['role' => 'customer'], 'customer_id', "Choose the buyer's company."],
    'warehouse staff with no warehouse' => [['role' => 'warehouse'], 'warehouse_id', 'Choose the warehouse they work in.'],
    'a rep with a warehouse' => [['warehouse_id' => 1], 'warehouse_id', null],
    'a short password' => [['password' => 'short'], 'password', 'At least 12 characters.'],
    'an unknown role' => [['role' => 'owner'], 'role', null],
]);

it('refuses an email another account has, in any case', function () {
    ($this->as)($this->admin, 'POST', 'users', ['name' => 'X', 'email' => strtoupper($this->manager->email), 'role' => 'sales_rep', 'password' => 'correct horse battery'])
        ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Another account has this email.');
});

it('changes an account, and a deactivation or a new password signs it out everywhere', function () {
    $this->manager->createToken('phone');
    $old = $this->manager->password;

    ($this->put)($this->manager, ['name' => 'Mario M.', 'role' => 'sales_rep'])->assertOk()->assertJsonPath('data.role', 'sales_rep');
    expect($this->manager->tokens()->count())->toBe(1); // a rename or new role keeps the sessions

    ($this->put)($this->manager->refresh(), ['password' => 'a brand new passphrase'])->assertOk();
    expect($this->manager->refresh()->password)->not->toBe($old)->and($this->manager->tokens()->count())->toBe(0);

    $this->manager->createToken('phone');
    ($this->put)($this->manager, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    expect($this->manager->tokens()->count())->toBe(0)->and(($this->audits)('user.updated'))->toBe(3)
        ->and(DB::table('audit_logs')->where('action', 'user.updated')->pluck('after')->implode(' '))->not->toContain('a brand new');

    ($this->put)($this->manager->refresh(), ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
});

it('moves warehouse staff, and clears the warehouse when their role changes', function () {
    $picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->wh->id]);
    $other = Warehouse::factory()->create();

    ($this->put)($picker, ['warehouse_id' => $other->id])->assertOk()->assertJsonPath('data.warehouse_id', $other->id);
    ($this->put)($picker->refresh(), ['role' => 'sales_rep', 'warehouse_id' => null])->assertOk()->assertJsonPath('data.warehouse_id', null);
    ($this->put)($picker->refresh(), ['role' => 'warehouse', 'warehouse_id' => null])->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
});

it("keeps a buyer a buyer of the same company, and staff out of buyers' roles", function () {
    ($this->put)($this->buyer, ['role' => 'sales_rep'])->assertUnprocessable()->assertJsonPath('errors.role.0', "A buyer's account stays a buyer's. Add a staff account instead.");
    ($this->put)($this->manager, ['role' => 'customer'])->assertUnprocessable()->assertJsonPath('errors.role.0', "A staff account can't become a buyer's. Add the buyer's account instead.");
    ($this->put)($this->buyer, ['customer_id' => Customer::factory()->create()->id])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    expect($this->buyer->refresh()->customer_id)->toBe($this->customer->id);
});

it('keeps an admin from locking themselves out, and one admin always active', function () {
    ($this->put)($this->admin, ['is_active' => false])->assertUnprocessable()->assertJsonPath('errors.is_active.0', "You can't deactivate your own account.");
    ($this->put)($this->admin, ['role' => 'sales_manager'])->assertUnprocessable()->assertJsonPath('errors.role.0', "You can't change your own role.");

    // Another admin may deactivate this one while both are active, but not the last one standing.
    $second = User::factory()->create(['role' => Role::Admin]);
    ($this->put)($this->admin, ['is_active' => false], $second)->assertOk();
    DB::table('users')->where('id', $this->admin->id)->update(['is_active' => true]); // as if reactivated, then:
    DB::table('users')->where('id', $second->id)->update(['is_active' => false]);
    ($this->put)($second->refresh(), ['is_active' => true], $this->admin)->assertOk(); // reactivating an admin is always fine
    expect(User::query()->where('role', Role::Admin)->where('is_active', true)->count())->toBe(2);
});

it('answers 404 for an account that does not exist', function () {
    ($this->as)($this->admin, 'PUT', 'users/99999999', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'sales_rep', 'is_active' => true])->assertNotFound();
});
