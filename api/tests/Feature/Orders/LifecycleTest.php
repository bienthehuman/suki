<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\RejectOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\Stock\PostStockMovement;
use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\OrderTransitions;
use App\Domain\Orders\StaleDraft;
use App\Domain\Stock\MovementType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->rep = User::factory()->create(['role' => Role::SalesRep]);
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->wh2 = app(CreateWarehouse::class)->handle(['code' => 'w2', 'name' => 'Two'], $this->admin);
    $this->newPicker = fn ($wh = null): User => User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => ($wh ?? $this->wh)->id]);
    $this->picker = ($this->newPicker)();
    $this->customer = Customer::factory()->create(['sales_rep_id' => $this->rep->id]);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->a = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'barcode' => 'abc-1', 'base_price' => Money::centavos(1_000)], $this->admin);
    $this->b = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'base_price' => Money::centavos(500)], $this->admin);
    foreach ([$this->a, $this->b] as $p) {
        app(PostStockMovement::class)->handle($p->id, $this->wh->id, 100, MovementType::Receipt, $this->admin);
    }
    $this->as = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $body);
    };
    $this->do = fn (User $user, Order $o, string $verb): TestResponse => ($this->as)($user, 'POST', "orders/{$o->id}/{$verb}", ['reason' => 'because']);
    $this->list = fn (Order $o): PickList => PickList::query()->where('order_id', $o->id)->sole();
    $this->pick = fn (Order $o, Product $p, int $qty, ?User $as = null, ?string $barcode = null): TestResponse => ($this->as)($as ?? $this->picker, 'POST', 'pick-lists/'.($this->list)($o)->id.'/lines/'.($this->lineId)($o, $p).'/pick', ['barcode' => $barcode ?? $p->barcode, 'qty' => $qty]);
    $this->unpick = fn (Order $o, Product $p, ?User $as = null): TestResponse => ($this->as)($as ?? $this->picker, 'POST', 'pick-lists/'.($this->list)($o)->id.'/lines/'.($this->lineId)($o, $p).'/unpick');
    $this->lineId = fn (Order $o, Product $p): int => (int) DB::table('pick_list_lines')->join('order_lines', 'order_lines.id', '=', 'pick_list_lines.order_line_id')->where('order_lines.order_id', $o->id)->where('order_lines.product_id', $p->id)->value('pick_list_lines.id');
    $this->problem = fn (TestResponse $r, int $status, string $slug) => $r->assertStatus($status)->assertJsonPath('type', fn (string $t) => str_ends_with($t, "/problems/{$slug}"));
    $this->levels = fn (): array => array_map(fn (Product $p) => array_map(intval(...), array_values((array) DB::table('stock_levels')->where('product_id', $p->id)->where('warehouse_id', $this->wh->id)->first(['on_hand', 'reserved']))), [$this->a, $this->b]);
    $this->clean = fn () => expect(app(StockReconciler::class)->drift())->toBe([]);
    /** An order for 5 of A and 2 of B, taken to a status by the real endpoints. */
    $this->order = function (string $status): Order {
        $pending = in_array($status, ['pending_approval', 'rejected'], true);
        $this->customer->forceFill(['is_on_hold' => $pending, 'hold_reason' => $pending ? 'x' : null])->save();
        $o = app(CreateDraftOrder::class)->handle($this->customer->id, [$this->a->id => 5, $this->b->id => 2], $this->rep);
        $steps = ['draft' => 0, 'pending_approval' => 1, 'approved' => 1, 'rejected' => 2, 'cancelled' => 2, 'picking' => 2, 'packed' => 3, 'shipped' => 4, 'invoiced' => 4][$status];
        if ($steps >= 1) {
            app(SubmitOrder::class)->handle($o->id, 1, $this->rep);
        }
        if ($status === 'rejected') {
            ($this->do)($this->manager, $o, 'reject')->assertOk();
        } elseif ($status === 'cancelled') {
            ($this->do)($this->manager, $o, 'cancel')->assertOk();
        } elseif ($steps >= 2) {
            ($this->as)($this->picker, 'POST', 'pick-lists/'.($this->list)($o)->id.'/claim')->assertOk();
            ($this->pick)($o, $this->a, 5)->assertOk();
            ($this->pick)($o, $this->b, 2)->assertOk();
        }
        if ($steps >= 3) {
            ($this->do)($this->picker, $o, 'pack')->assertOk();
        }
        if ($steps >= 4) {
            ($this->do)($this->picker, $o, 'ship')->assertOk();
        }
        if ($status === 'invoiced') {
            app(InvoiceOrder::class)->handle($o->id, $this->manager);
        }

        return $o->refresh();
    };
});

// --- T5: the transition table, all of it

it('T5: refuses every move that is not in the table with 409, and changes nothing', function (string $status) {
    $actions = ['approve' => ['ApproveOrder', $this->manager], 'reject' => ['RejectOrder', $this->manager], 'cancel' => ['CancelOrder', $this->manager],
        'pack' => ['PackOrder', $this->picker], 'unpack' => ['UnpackOrder', $this->picker], 'ship' => ['ShipOrder', $this->picker]];
    $o = ($this->order)($status);
    $before = [$o->getAttributes(), ($this->levels)(), DB::table('audit_logs')->count(), DB::table('stock_movements')->count()];
    $refused = 0;

    foreach ($actions as $verb => [$action, $user]) {
        if (array_filter(OrderTransitions::all(), fn (array $t) => $t[0]->value === $status && $t[2] === $action) !== []) {
            continue; // allowed: covered below
        }
        $response = ($this->do)($user, $o, $verb);
        if ($user === $this->picker && in_array($status, ['draft', 'pending_approval', 'rejected'], true)) {
            ($this->problem)($response, 404, 'not-found'); // no pick list yet, so the warehouse can't see it
        } else {
            ($this->problem)($response, 409, 'invalid-transition');
            expect($response->json('errors.status'))->toBe($status);
        }
        $refused++;
        expect([$o->refresh()->getAttributes(), ($this->levels)(), DB::table('audit_logs')->count(), DB::table('stock_movements')->count()])->toBe($before);
    }

    expect($refused)->toBeGreaterThan(0);
})->with(array_column(OrderStatus::cases(), 'value'));

it('T5: refuses submitting, editing, claiming, assigning and picking at the wrong time', function (string $status) {
    $o = ($this->order)($status);
    foreach ([($this->as)($this->rep, 'POST', "orders/{$o->id}/submit", ['version' => 1]), ($this->as)($this->rep, 'PUT', "orders/{$o->id}/lines", ['version' => 1, 'lines' => [['product_id' => $this->a->id, 'qty' => 1]]])] as $r) {
        ($this->problem)($r, 409, 'invalid-transition');
    }

    if (in_array($status, ['packed', 'shipped', 'invoiced', 'cancelled'], true)) {
        $list = ($this->list)($o)->id;
        ($this->problem)(($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim"), 409, 'invalid-transition');
        ($this->problem)(($this->as)($this->manager, 'POST', "pick-lists/{$list}/assign", ['user_id' => $this->picker->id]), 409, 'invalid-transition');
        ($this->problem)(($this->pick)($o, $this->a, 1), 409, 'invalid-transition');
        ($this->problem)(($this->unpick)($o, $this->a), 409, 'invalid-transition');
    }
    expect($o->refresh()->status->value)->toBe($status);
})->with(['pending_approval', 'approved', 'picking', 'packed', 'shipped', 'invoiced', 'cancelled', 'rejected']);

// --- T6 and the other ways out

it('T6: cancelling an approved order releases its stock and voids its pick list', function () {
    $o = ($this->order)('approved');
    expect(($this->levels)())->toBe([[100, 5], [100, 2]]);

    ($this->do)($this->buyer, $o, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancellation_reason', 'because');
    expect(($this->levels)())->toBe([[100, 0], [100, 0]])->and(($this->list)($o)->status->value)->toBe('voided')->and(($this->list)($o)->voided_at)->not->toBeNull()
        ->and($o->refresh()->cancelled_at)->not->toBeNull()->and((int) $o->getAttribute('cancelled_by'))->toBe($this->buyer->id)
        ->and(DB::table('stock_movements')->where('type', '<>', 'receipt')->count())->toBe(0);
    ($this->clean)();

    // Available again: someone else can order all of it.
    $again = app(CreateDraftOrder::class)->handle($this->customer->id, [$this->a->id => 100], $this->rep);
    ($this->as)($this->rep, 'POST', "orders/{$again->id}/submit", ['version' => 1])->assertOk();
});

it('cancels from every status before shipping, and releases only what was reserved', function (string $status, array $held) {
    $other = ($this->order)('approved');
    $o = ($this->order)($status);
    expect(($this->levels)())->toBe([[100, 5 + $held[0]], [100, 2 + $held[1]]]);
    ($this->do)($this->manager, $o, 'cancel')->assertOk();
    expect(($this->levels)())->toBe([[100, 5], [100, 2]])->and($other->refresh()->status->value)->toBe('approved')
        ->and(($this->list)($other)->status->value)->toBe('open');
    ($this->clean)();
})->with([['draft', [0, 0]], ['pending_approval', [5, 2]], ['approved', [5, 2]], ['picking', [5, 2]], ['packed', [5, 2]]]);

it('lets an owner cancel until picking starts, and only a manager or admin after', function (string $status, int $owner) {
    foreach (['buyer', 'rep'] as $who) {
        ($this->do)($this->{$who}, ($this->order)($status), 'cancel')->assertStatus($owner);
    }
    ($this->do)($this->admin, ($this->order)($status), 'cancel')->assertOk();
    ($this->clean)();
})->with([['draft', 200], ['pending_approval', 200], ['approved', 200], ['picking', 403], ['packed', 403]]);

it('needs a reason to cancel or reject', function (mixed $reason) {
    $o = ($this->order)('pending_approval');
    foreach (['cancel', 'reject'] as $verb) {
        ($this->problem)(($this->as)($this->manager, 'POST', "orders/{$o->id}/{$verb}", ['reason' => $reason]), 422, 'validation');
    }
    expect(($this->levels)())->toBe([[100, 5], [100, 2]]);
})->with([null, '', '   ', str_repeat('x', 256)]);

it('approves a pending order: pick list, approver and all, with no second credit check', function () {
    $o = ($this->order)('pending_approval'); // the customer is still on hold
    ($this->do)($this->manager, $o, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');
    $o->refresh();

    expect($o->approved_by)->toBe($this->manager->id)->and($o->approved_at)->not->toBeNull()
        ->and(($this->list)($o)->lines()->pluck('qty_to_pick')->map(fn ($v): int => (int) $v)->all())->toBe([5, 2])->and(($this->levels)())->toBe([[100, 5], [100, 2]]);
    ($this->clean)();
});

it('rejects a pending order and releases its stock', function () {
    $o = ($this->order)('pending_approval');
    ($this->do)($this->manager, $o, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'because');
    expect(($this->levels)())->toBe([[100, 0], [100, 0]])->and((int) $o->refresh()->getAttribute('rejected_by'))->toBe($this->manager->id);
    ($this->clean)();
});

// --- pick, pack, ship

it('takes an order from approved to shipped, and its stock with it', function () {
    $o = ($this->order)('approved');
    $list = ($this->list)($o)->id;
    ($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim")->assertOk()->assertJsonPath('data.assigned_to', $this->picker->id)->assertJsonPath('data.order_status', 'approved');
    ($this->pick)($o, $this->a, 2, null, ' ABC-1 ')->assertOk()->assertJsonPath('data.order_status', 'picking')->assertJsonPath('data.lines.0.qty_picked', 2);
    ($this->problem)(($this->do)($this->picker, $o, 'pack'), 422, 'validation');
    ($this->pick)($o, $this->a, 3, null, 'abc-1')->assertOk()->assertJsonPath('data.lines.0.qty_picked', 5);
    ($this->pick)($o, $this->b, 2)->assertOk();
    expect(($this->levels)())->toBe([[100, 5], [100, 2]]); // picking moves nothing

    ($this->do)($this->picker, $o, 'pack')->assertOk()->assertJsonPath('data.order_status', 'packed')->assertJsonPath('data.status', 'picked');
    ($this->do)($this->picker, $o, 'ship')->assertOk()->assertJsonPath('data.order_status', 'shipped');
    expect(($this->levels)())->toBe([[95, 0], [98, 0]])->and($o->refresh()->shipped_at)->not->toBeNull();
    $moves = DB::table('stock_movements')->where('type', 'shipment')->orderBy('id')->get();
    expect($moves->pluck('qty')->map(fn ($v): int => (int) $v)->all())->toBe([-5, -2])->and($moves->pluck('reference_type')->unique()->all())->toBe(['order'])
        ->and((int) $moves[0]->reference_id)->toBe($o->id)->and((int) $moves[0]->created_by)->toBe($this->picker->id);
    ($this->clean)();

    $trail = DB::table('audit_logs')->where('subject_type', 'order')->where('subject_id', $o->id)->orderBy('id')->pluck('action')->all();
    expect($trail)->toBe(['order.created', 'order.submitted', 'order.picking', 'order.packed', 'order.shipped']);
});

it('records nothing when the wrong barcode is scanned', function () {
    $o = ($this->order)('approved');
    ($this->as)($this->picker, 'POST', 'pick-lists/'.($this->list)($o)->id.'/claim');
    $audits = DB::table('audit_logs')->count();
    ($this->problem)(($this->pick)($o, $this->a, 1, null, $this->b->barcode), 422, 'barcode-mismatch');

    expect($o->refresh()->status->value)->toBe('approved')->and((int) DB::table('pick_list_lines')->sum('qty_picked'))->toBe(0)->and(DB::table('audit_logs')->count())->toBe($audits);
});

it('never picks more than the line needs', function () {
    $o = ($this->order)('approved');
    ($this->as)($this->picker, 'POST', 'pick-lists/'.($this->list)($o)->id.'/claim');
    foreach ([0, -1, 6] as $qty) {
        ($this->problem)(($this->pick)($o, $this->a, $qty), 422, 'validation');
    }
    ($this->pick)($o, $this->a, 5)->assertOk();
    ($this->problem)(($this->pick)($o, $this->a, 1), 422, 'validation');
});

it('keeps how each pick was scanned: on the line its last, in the audit row each, camera when left out (S4)', function () {
    $o = ($this->order)('approved');
    $list = ($this->list)($o)->id;
    $line = ($this->lineId)($o, $this->a);
    $path = "pick-lists/{$list}/lines/{$line}/pick";
    ($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim")->assertOk();

    ($this->pick)($o, $this->a, 1)->assertOk()->assertJsonPath('data.lines.0.pick_source', 'camera')->assertJsonPath('data.lines.1.pick_source', null);
    ($this->as)($this->picker, 'POST', $path, ['barcode' => $this->a->barcode, 'qty' => 1, 'source' => 'wedge'])->assertOk()->assertJsonPath('data.lines.0.pick_source', 'wedge');
    ($this->as)($this->picker, 'POST', $path, ['barcode' => $this->a->barcode, 'qty' => 1, 'source' => 'manual'])->assertOk()->assertJsonPath('data.lines.0.pick_source', 'manual');
    ($this->problem)(($this->as)($this->picker, 'POST', $path, ['barcode' => $this->a->barcode, 'qty' => 1, 'source' => 'radio']), 422, 'validation');

    $sources = DB::table('audit_logs')->where('action', 'pick_list.picked')->orderBy('id')->pluck('after')->map(fn (string $after): mixed => json_decode($after, true)['source'])->all();
    expect($sources)->toBe(['camera', 'wedge', 'manual'])->and(DB::table('pick_list_lines')->where('id', $line)->value('qty_picked'))->toEqual(3);

    ($this->unpick)($o, $this->a)->assertOk()->assertJsonPath('data.lines.0.pick_source', null);
});

it('puts a line back, and then the order cannot be packed', function () {
    $o = ($this->order)('picking');
    ($this->unpick)($o, $this->a)->assertOk()->assertJsonPath('data.lines.0.qty_picked', 0)->assertJsonPath('data.lines.1.qty_picked', 2)->assertJsonPath('data.order_status', 'picking');
    expect(DB::table('pick_list_lines')->where('id', ($this->lineId)($o, $this->a))->value('picked_by'))->toBeNull();
    ($this->problem)(($this->do)($this->picker, $o, 'pack'), 422, 'validation');
});

it('reopens a packed order to fix a pick', function () {
    $o = ($this->order)('packed');
    ($this->do)($this->picker, $o, 'unpack')->assertOk()->assertJsonPath('data.order_status', 'picking')->assertJsonPath('data.status', 'open');
    ($this->unpick)($o, $this->b)->assertOk();
    ($this->pick)($o, $this->b, 2)->assertOk();
    ($this->do)($this->picker, $o, 'pack')->assertOk();
    ($this->clean)();
});

it('lets only the assigned picker work a list', function () {
    $o = ($this->order)('approved');
    $list = ($this->list)($o)->id;
    $second = ($this->newPicker)();
    ($this->problem)(($this->pick)($o, $this->a, 1), 403, 'forbidden'); // not claimed yet

    ($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim")->assertOk();
    ($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim")->assertOk(); // again: no change
    ($this->problem)(($this->as)($second, 'POST', "pick-lists/{$list}/claim"), 409, 'already-claimed');
    ($this->pick)($o, $this->a, 1)->assertOk();
    ($this->problem)(($this->pick)($o, $this->a, 1, $second), 403, 'forbidden');
    ($this->problem)(($this->unpick)($o, $this->a, $second), 403, 'forbidden');

    ($this->as)($this->manager, 'POST', "pick-lists/{$list}/assign", ['user_id' => $second->id])->assertOk()->assertJsonPath('data.assigned_to', $second->id);
    ($this->pick)($o, $this->a, 1, $second)->assertOk()->assertJsonPath('data.lines.0.qty_picked', 2);
    ($this->problem)(($this->pick)($o, $this->a, 1), 403, 'forbidden');
    expect(DB::table('audit_logs')->where('action', 'pick_list.claimed')->count())->toBe(1);
});

it('assigns only to an active picker of that warehouse', function (string $who) {
    $user = match ($who) {
        'a rep' => $this->rep,
        'another warehouse' => ($this->newPicker)($this->wh2),
        'inactive' => tap(($this->newPicker)(), fn (User $u) => $u->forceFill(['is_active' => false])->save()),
        'nobody' => new User(['id' => 0])->forceFill(['id' => 999_999]),
    };
    $list = ($this->list)(($this->order)('approved'))->id;
    ($this->problem)(($this->as)($this->admin, 'POST', "pick-lists/{$list}/assign", ['user_id' => $user->id]), 422, 'validation');
})->with(['a rep', 'another warehouse', 'inactive', 'nobody']);

it("offers a manager only the active pickers of a list's warehouse, and names who has it", function () {
    $o = ($this->order)('approved');
    $list = ($this->list)($o)->id;
    $second = ($this->newPicker)();
    ($this->newPicker)($this->wh2);
    tap(($this->newPicker)(), fn (User $u) => $u->forceFill(['is_active' => false])->save());

    $ids = ($this->as)($this->manager, 'GET', "pick-lists/{$list}/pickers")->assertOk()->json('data.*.id');
    expect($ids)->toEqualCanonicalizing([$this->picker->id, $second->id]);
    ($this->problem)(($this->as)($this->picker, 'GET', "pick-lists/{$list}/pickers"), 403, 'forbidden');

    ($this->as)($this->manager, 'POST', "pick-lists/{$list}/assign", ['user_id' => $second->id])->assertOk()->assertJsonPath('data.assignee_name', $second->name);
    expect(collect(($this->as)($this->manager, 'GET', 'pick-lists')->json('data'))->firstWhere('id', $list)['assignee_name'])->toBe($second->name);
});

it('keeps a line to its own list', function () {
    [$one, $two] = [($this->order)('approved'), ($this->order)('approved')];
    $list = ($this->list)($one)->id;
    ($this->as)($this->picker, 'POST', "pick-lists/{$list}/claim");
    $line = ($this->lineId)($two, $this->a);
    ($this->problem)(($this->as)($this->picker, 'POST', "pick-lists/{$list}/lines/{$line}/pick", ['barcode' => $this->a->barcode, 'qty' => 1]), 404, 'not-found');
});

// --- who may do what

it('hides orders and pick lists from other warehouses', function () {
    $other = ($this->newPicker)($this->wh2);
    $o = ($this->order)('picking');
    $list = ($this->list)($o)->id;
    $line = ($this->lineId)($o, $this->a);
    $uris = [['GET', "pick-lists/{$list}"], ['POST', "pick-lists/{$list}/claim"], ['POST', "pick-lists/{$list}/lines/{$line}/pick"], ['POST', "pick-lists/{$list}/lines/{$line}/unpick"],
        ['POST', "orders/{$o->id}/pack"], ['POST', "orders/{$o->id}/unpack"], ['POST', "orders/{$o->id}/ship"]];

    foreach ($uris as [$method, $uri]) {
        ($this->problem)(($this->as)($other, $method, $uri, ['barcode' => $this->a->barcode, 'qty' => 1]), 404, 'not-found');
    }
    ($this->as)($other, 'GET', 'pick-lists')->assertOk()->assertJsonPath('data', []);
});

it('allows each action to exactly the roles in the matrix', function (string $verb, string $status, array $allowed) {
    foreach (['admin', 'manager', 'rep', 'buyer', 'picker'] as $who) {
        $o = ($this->order)($status);
        $code = ($this->do)($this->{$who}, $o, $verb)->status();
        expect($code)->toBe(in_array($who, $allowed, true) ? 200 : ($who === 'picker' && in_array($verb, ['approve', 'reject', 'cancel'], true) ? 404 : 403), "{$who} {$verb}");
    }
})->with([
    ['approve', 'pending_approval', ['manager']],
    ['reject', 'pending_approval', ['manager']],
    ['cancel', 'approved', ['admin', 'manager', 'rep', 'buyer']],
    ['pack', 'picking', ['picker']],
    ['unpack', 'packed', ['picker']],
    ['ship', 'packed', ['picker']],
]);

it('allows each pick list action to exactly the roles in the matrix', function (string $verb, array $allowed, array $hidden) {
    foreach (['admin', 'manager', 'rep', 'buyer', 'picker'] as $who) {
        $o = ($this->order)('approved');
        $list = ($this->list)($o)->id;
        if (in_array($verb, ['pick', 'unpick'], true)) {
            $o = ($this->order)('picking');
            $list = ($this->list)($o)->id.'/lines/'.($this->lineId)($o, $this->a);
            ($this->unpick)($o, $this->a);
        }
        $response = $verb === 'show' ? ($this->as)($this->{$who}, 'GET', "pick-lists/{$list}") : ($this->as)($this->{$who}, 'POST', "pick-lists/{$list}/{$verb}", ['user_id' => $this->picker->id, 'barcode' => $this->a->barcode, 'qty' => 1]);
        expect($response->status())->toBe(match (true) {
            in_array($who, $allowed, true) => 200,
            in_array($who, $hidden, true) => 404,
            default => 403,
        }, "{$who} {$verb}");
    }
})->with([
    ['show', ['admin', 'manager', 'picker'], ['rep', 'buyer']],
    ['claim', ['picker'], ['rep', 'buyer']],
    ['assign', ['admin', 'manager'], ['rep', 'buyer']],
    ['pick', ['picker'], ['rep', 'buyer']],
    ['unpick', ['picker'], ['rep', 'buyer']],
]);

it('shows warehouse staff no prices or totals, anywhere', function () {
    $o = ($this->order)('picking');
    $list = ($this->list)($o)->id;
    $bodies = [($this->as)($this->picker, 'GET', 'pick-lists'), ($this->as)($this->picker, 'GET', "pick-lists/{$list}"), ($this->do)($this->picker, $o, 'pack'), ($this->do)($this->picker, $o, 'ship')];

    foreach ($bodies as $response) {
        $response->assertOk();
        // Keys and peso amounts, not words: a factory company can be called "Price, Hahn and Smith".
        expect($response->getContent())->not->toMatch('/"\w*(price|total|amount)\w*"\s*:|₱/i');
    }
    ($this->problem)(($this->as)($this->picker, 'GET', "orders/{$o->id}"), 404, 'not-found');
});

it('lists pick lists by status and assignment, a page at a time', function () {
    [$mine, $free, $done] = [($this->order)('picking'), ($this->order)('approved'), ($this->order)('shipped')];
    $ids = fn (string $query, ?User $as = null) => ($this->as)($as ?? $this->picker, 'GET', "pick-lists?{$query}")->assertOk()->json('data.*.order_id');

    expect($ids(''))->toBe([$mine->id, $free->id, $done->id])->and($ids('assigned=me&status=open'))->toBe([$mine->id])
        ->and($ids('assigned=none'))->toBe([$free->id])->and($ids('status=picked'))->toBe([$done->id])->and($ids('', $this->manager))->toHaveCount(3);

    $page = ($this->as)($this->picker, 'GET', 'pick-lists?limit=2');
    expect($page->json('data'))->toHaveCount(2)->and($ids('limit=2&cursor='.$page->json('meta.next_cursor')))->toBe([$done->id]);
    foreach (['assigned=you', 'status=lost', 'limit=0', 'cursor=x'] as $bad) {
        ($this->problem)(($this->as)($this->picker, 'GET', "pick-lists?{$bad}"), 422, 'validation');
    }
    foreach ([$this->rep, $this->buyer] as $user) {
        ($this->problem)(($this->as)($user, 'GET', 'pick-lists'), 403, 'forbidden');
    }
});

it('needs a login', function () {
    foreach (['orders/1/approve', 'orders/1/reject', 'orders/1/cancel', 'orders/1/pack', 'orders/1/unpack', 'orders/1/ship', 'pick-lists/1/claim', 'pick-lists/1/assign', 'pick-lists/1/lines/1/pick', 'pick-lists/1/lines/1/unpick'] as $uri) {
        ($this->problem)($this->postJson("/api/v1/{$uri}"), 401, 'unauthenticated');
    }
    ($this->problem)($this->getJson('/api/v1/pick-lists'), 401, 'unauthenticated');
});

it('checks the reason whoever calls the action, not just over HTTP', function (string $action, string $reason) {
    $o = ($this->order)('pending_approval');
    expect(fn () => app($action)->handle($o->id, $reason, $this->manager))->toThrow(ValidationException::class);
})->with([CancelOrder::class, RejectOrder::class])->with(['', '  ', str_repeat('x', 256)]);

it('releases nothing when the draft it read was changed and submitted before it got the lock', function () {
    $o = ($this->order)('draft');
    $done = false;
    DB::listen(function ($query) use (&$done, $o): void {
        if (! $done && preg_match('/stock_levels.*(for update|updlock)/is', $query->sql)) {
            $done = true;
            DB::table('order_lines')->where('order_id', $o->id)->where('product_id', $this->a->id)->update(['qty' => 1]);
            DB::table('orders')->where('id', $o->id)->update(['status' => 'approved', 'version' => 2]);
            DB::table('stock_levels')->where('product_id', $this->a->id)->where('warehouse_id', $this->wh->id)->update(['reserved' => 10]);
        }
    });

    expect(fn () => app(CancelOrder::class)->handle($o->id, 'x', $this->manager))->toThrow(StaleDraft::class);
    expect($done)->toBeTrue();
});

it('reads before it writes, in every action, so that submits cannot deadlock on SQL Server', function () {
    $wrote = null;
    $broken = [];
    $seen = 0;
    DB::listen(function ($query) use (&$wrote, &$broken, &$seen): void {
        if (DB::transactionLevel() < 2) { // 1 is the test's own transaction
            $wrote = null;

            return;
        }
        $sql = str_replace(['`', '"', '[', ']'], '', strtolower($query->sql));
        if (! preg_match('/(?:from|into|update) (orders|order_lines|pick_lists|pick_list_lines|invoices)\b/', $sql, $table)) {
            return;
        }
        if (! str_starts_with($sql, 'select')) {
            $wrote = $table[1];
        } elseif ($wrote !== null && ! preg_match('/where (\w+\.)?id = /', $sql)) {
            $broken[] = "wrote {$wrote}, then: {$sql}";
        }
        $seen++;
    });

    $shipped = ($this->order)('shipped');
    $return = ($this->as)($this->picker, 'POST', "orders/{$shipped->id}/returns", ['reason' => 'x', 'lines' => [['product_id' => $this->a->id, 'qty' => 1]]])->assertCreated()->json('data.id');
    ($this->as)($this->manager, 'POST', "returns/{$return}/approve")->assertOk();
    $o = ($this->order)('packed');
    ($this->do)($this->picker, $o, 'unpack')->assertOk();
    ($this->unpick)($o, $this->a)->assertOk();
    ($this->do)($this->manager, $o, 'cancel')->assertOk();
    ($this->as)($this->manager, 'POST', 'pick-lists/'.($this->list)(($this->order)('approved'))->id.'/assign', ['user_id' => $this->picker->id])->assertOk();
    ($this->do)($this->manager, ($this->order)('pending_approval'), 'approve')->assertOk();
    ($this->order)('rejected');
    $invoice = Invoice::query()->where('order_id', ($this->order)('invoiced')->id)->sole()->id;
    foreach (['mark-paid', 'unmark-paid', 'void'] as $verb) {
        ($this->as)($this->admin, 'POST', "invoices/{$invoice}/{$verb}", ['reason' => 'x'])->assertOk();
    }
    $draft = ($this->order)('draft');
    ($this->as)($this->rep, 'PUT', "orders/{$draft->id}/lines", ['version' => 1, 'lines' => [['product_id' => $this->b->id, 'qty' => 1]]])->assertOk();
    ($this->as)($this->rep, 'PUT', "orders/{$draft->id}/warehouse", ['version' => 2, 'warehouse_id' => $this->wh2->id])->assertOk();

    expect(array_values(array_unique($broken)))->toBe([])->and($seen)->toBeGreaterThan(50);
});

it('asks the same number of questions however many pick lists it shows', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->as)($this->picker, 'GET', 'pick-lists')->assertOk();

        return count(DB::getQueryLog());
    };
    ($this->order)('approved');
    $one = $count();
    ($this->order)('approved');
    ($this->order)('approved');
    expect($count())->toBe($one);
});
