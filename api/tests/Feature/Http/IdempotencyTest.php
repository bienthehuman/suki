<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\PickLists\ClaimPickList;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Domain\Money;
use App\Http\Middleware\DropResponse;
use App\Http\Middleware\Idempotent;
use App\Http\Testing\TruncatedResponse;
use App\Models\Customer;
use App\Models\PickList;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutIdempotencyKeys();
    $admin = User::factory()->create(['role' => Role::Admin]);
    $wh = app(CreateWarehouse::class)->handle(['code' => 'W1', 'name' => 'One'], $admin);
    $this->picker = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $wh->id]);
    $this->product = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'barcode' => 'idem-1', 'base_price' => Money::centavos(1_000)], $admin);
    app(ReceiveStock::class)->handle($wh->id, [$this->product->id => 50], $this->picker);
    $rep = User::factory()->create(['role' => Role::SalesRep]);
    $customer = Customer::factory()->create(['sales_rep_id' => $rep->id, 'credit_limit' => Money::centavos(1_000_000_000)]);
    $customer->forceFill(['warehouse_id' => $wh->id])->save();
    $order = app(CreateDraftOrder::class)->handle($customer->id, [$this->product->id => 5], $rep);
    app(SubmitOrder::class)->handle($order->id, 1, $rep);
    $this->list = PickList::query()->where('order_id', $order->id)->sole();
    app(ClaimPickList::class)->handle($this->list->id, $this->picker);
    $this->line = $this->list->lines()->sole();

    $this->post = function (string $uri, array $body, ?string $key, ?User $as = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($as ?? $this->picker, 'sanctum')->postJson("/api/v1/{$uri}", $body, $key === null ? [] : ['Idempotency-Key' => $key]);
    };
    $this->pick = fn (int $qty, ?string $key, ?User $as = null): TestResponse => ($this->post)("pick-lists/{$this->list->id}/lines/{$this->line->id}/pick", ['barcode' => 'idem-1', 'qty' => $qty], $key, $as);
    $this->picked = fn (): int => (int) DB::table('pick_list_lines')->where('id', $this->line->id)->value('qty_picked');
});

it('gives a replayed response its own request ID', function () {
    $key = (string) Str::uuid();
    $first = ($this->pick)(2, $key)->assertOk();
    $again = ($this->pick)(2, $key)->assertHeader('Idempotent-Replayed', 'true');

    expect($again->headers->get('X-Request-Id'))->not->toBeNull()
        ->not->toBe($first->headers->get('X-Request-Id'));
});

// Test 9 (docs/BUILD_PLAN.md).
it('records a pick replayed with the same key once, and returns the same response', function () {
    $key = (string) Str::uuid();
    $first = ($this->pick)(2, $key)->assertOk();
    $again = ($this->pick)(2, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect($first->headers->has('Idempotent-Replayed'))->toBeFalse()
        ->and($again->json())->toEqual($first->json())
        ->and(($this->picked)())->toBe(2);

    ($this->pick)(2, strtoupper($key))->assertHeader('Idempotent-Replayed', 'true'); // a UUID's case doesn't matter
    ($this->pick)(2, (string) Str::uuid())->assertOk(); // a new key is a new pick
    expect(($this->picked)())->toBe(4);
});

it('refuses the same key for a different request, and does nothing', function () {
    $key = (string) Str::uuid();
    ($this->pick)(2, $key)->assertOk();

    ($this->pick)(3, $key)->assertStatus(422)->assertJsonPath('type', fn (string $t) => str_ends_with($t, '/idempotency-key-reused'));
    ($this->post)("pick-lists/{$this->list->id}/lines/{$this->line->id}/unpick", [], $key)->assertStatus(422)->assertJsonPath('type', fn (string $t) => str_ends_with($t, '/idempotency-key-reused'));
    expect(($this->picked)())->toBe(2);
});

it('needs a UUID key on every warehouse POST', function (?string $key, string $message) {
    ($this->pick)(2, $key)->assertStatus(422)->assertJsonPath('errors.Idempotency-Key.0', $message);
    expect(($this->picked)())->toBe(0)->and(DB::table('idempotency_keys')->count())->toBe(0);
})->with([
    'missing' => [null, 'Send an Idempotency-Key header: a UUID, new for each action and the same for its retries.'],
    'not a UUID' => ['retry-1', 'The Idempotency-Key header must be a UUID.'],
]);

it('scopes keys to the user', function () {
    $key = (string) Str::uuid();
    $other = User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => $this->picker->warehouse_id]);
    ($this->pick)(2, $key)->assertOk();

    // Another picker's request with the same key is their own: it runs, and is refused (the list isn't theirs).
    $theirs = ($this->pick)(2, $key, $other)->assertForbidden();
    expect($theirs->headers->has('Idempotent-Replayed'))->toBeFalse();
    expect(($this->picked)())->toBe(2);
});

it('replays a refusal too, but lets a retry run after a server error', function () {
    $key = (string) Str::uuid();
    ($this->pick)(99, $key)->assertStatus(422);
    ($this->pick)(99, $key)->assertStatus(422)->assertHeader('Idempotent-Replayed', 'true')->assertHeader('Content-Type', 'application/problem+json');

    // A 5xx: the action didn't finish, as far as the client knows. The key is let go.
    $calls = 0;
    Route::post('/api/v1/_idempotency-probe', function () use (&$calls) {
        $calls++;

        return response()->json(['call' => $calls], $calls === 1 ? 503 : 201);
    })->middleware(['auth:sanctum', Idempotent::class]);
    $probe = (string) Str::uuid();
    ($this->post)('_idempotency-probe', [], $probe)->assertStatus(503);
    ($this->post)('_idempotency-probe', [], $probe)->assertCreated()->assertJsonPath('call', 2);
    ($this->post)('_idempotency-probe', [], $probe)->assertCreated()->assertJsonPath('call', 2)->assertHeader('Idempotent-Replayed', 'true');
    expect($calls)->toBe(2);
});

it('makes a retry wait for the first request, then gives up, and takes over a claim whose request died', function () {
    $key = (string) Str::uuid();
    ($this->pick)(2, $key)->assertOk();
    $row = fn () => DB::table('idempotency_keys')->where('idempotency_key', $key);

    // Still running (no response yet): the retry waits, then says so.
    config(['app.idempotency_wait_seconds' => 1]);
    $row()->update(['response_status' => null, 'response_body' => null, 'created_at' => now()]);
    $started = microtime(true);
    ($this->pick)(2, $key)->assertStatus(409)->assertJsonPath('type', fn (string $t) => str_ends_with($t, '/idempotency-key-in-use'));
    expect(microtime(true) - $started)->toBeGreaterThanOrEqual(1.0);

    // Claimed long ago with no response: that request died. The retry runs the action.
    $row()->update(['created_at' => now()->subSeconds(Idempotent::ABANDONED_SECONDS + 1)]);
    ($this->pick)(2, $key)->assertOk();
    expect(($this->picked)())->toBe(4)->and((int) $row()->value('response_status'))->toBe(200);
});

it('covers exactly the warehouse POSTs', function () {
    $guarded = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array(Idempotent::class, $route->gatherMiddleware(), true))
        ->map(fn ($route) => $route->getName())->sort()->values()->all();

    expect($guarded)->toBe([
        'v1.orders.pack', 'v1.orders.returns.store', 'v1.orders.ship', 'v1.orders.unpack',
        'v1.pick-lists.claim', 'v1.pick-lists.pick', 'v1.pick-lists.unpick',
        'v1.stock-counts.store', 'v1.stock-receipts.store',
        'v1.transfers.receive', 'v1.transfers.ship',
    ]);
});

it('forgets keys after 7 days', function () {
    $user = $this->picker->id;
    $row = fn (string $key, string $at) => ['user_id' => $user, 'idempotency_key' => $key, 'method' => 'POST', 'path' => '/x', 'request_hash' => str_repeat('a', 64), 'response_status' => 200, 'created_at' => $at];
    DB::table('idempotency_keys')->insert([$row('old', now()->subDays(7)->subMinute()->toDateTimeString()), $row('recent', now()->subDays(7)->addMinute()->toDateTimeString())]);

    $this->artisan('idempotency:prune')->assertSuccessful();
    expect(DB::table('idempotency_keys')->pluck('idempotency_key')->all())->toBe(['recent']);
});

// The warehouse app's test 6 (suki-app docs/BUILD_PLAN.md): the pick is committed, the
// response is lost on the way back, and the app's retry with the same key is replayed.
it('drops the response after a pick is committed, and replays it to the retry', function () {
    app()->instance('env', 'demo');
    $key = (string) Str::uuid();
    app('auth')->forgetGuards();

    $dropped = $this->actingAs($this->picker, 'sanctum')->postJson(
        "/api/v1/pick-lists/{$this->list->id}/lines/{$this->line->id}/pick",
        ['barcode' => 'idem-1', 'qty' => 2],
        ['Idempotency-Key' => $key, DropResponse::HEADER => '1'],
    );

    expect($dropped->baseResponse)->toBeInstanceOf(TruncatedResponse::class)
        ->and((int) $dropped->headers->get('Content-Length'))->toBeGreaterThan(strlen($dropped->baseResponse->sentContent()))
        ->and(($this->picked)())->toBe(2);

    $retry = ($this->pick)(2, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect($retry->json())->toEqual(json_decode((string) $dropped->baseResponse->getContent(), true))
        ->and(($this->picked)())->toBe(2);
});

it('ignores the drop header outside local and demo', function (string $env) {
    app()->instance('env', $env);
    app('auth')->forgetGuards();

    $response = $this->actingAs($this->picker, 'sanctum')->postJson(
        "/api/v1/pick-lists/{$this->list->id}/lines/{$this->line->id}/pick",
        ['barcode' => 'idem-1', 'qty' => 1],
        ['Idempotency-Key' => (string) Str::uuid(), DropResponse::HEADER => '1'],
    )->assertOk();

    expect($response->baseResponse)->not->toBeInstanceOf(TruncatedResponse::class);
})->with(['production', 'testing', 'staging']);
