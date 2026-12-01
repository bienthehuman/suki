<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Stock\PostStockMovement;
use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\ReserveStock;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\MovementType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->wh = app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->other = app(CreateWarehouse::class)->handle(['code' => 'w2', 'name' => 'Two'], $this->admin);
    $this->product = function (int $qty): Product {
        $p = app(CreateProduct::class)->handle(Product::factory()->raw(), $this->admin);
        if ($qty > 0) {
            app(PostStockMovement::class)->handle($p->id, $this->wh->id, $qty, MovementType::Receipt, $this->admin);
        }

        return $p;
    };
    $this->level = fn (Product $p, $wh = null): array => array_map(intval(...), (array) DB::table('stock_levels')->where('product_id', $p->id)->where('warehouse_id', ($wh ?? $this->wh)->id)->first(['on_hand', 'reserved']));
    $this->reserve = fn (array $lines) => DB::transaction(fn () => app(ReserveStock::class)->handle($this->wh->id, $lines));
    $this->release = fn (array $lines) => DB::transaction(fn () => app(ReleaseStock::class)->handle($this->wh->id, $lines));
});

it('reserves up to the last available unit, in that warehouse only', function () {
    $p = ($this->product)(5);
    ($this->reserve)([$p->id => 3]);
    ($this->reserve)([$p->id => 2]);

    expect(($this->level)($p))->toBe(['on_hand' => 5, 'reserved' => 5])->and(($this->level)($p, $this->other))->toBe(['on_hand' => 0, 'reserved' => 0]);
    expect(fn () => ($this->reserve)([$p->id => 1]))->toThrow(InsufficientStock::class);
});

it('lists every short line, and reserves none of the order', function () {
    [$a, $b, $c] = [($this->product)(4), ($this->product)(10), ($this->product)(0)];
    ($this->reserve)([$a->id => 1]);

    try {
        ($this->reserve)([$c->id => 3, $b->id => 10, $a->id => 10]);
        $this->fail('Reserved stock that is not there.');
    } catch (InsufficientStock $e) {
        expect($e->getMessage())->toBe("2 lines can't be reserved.")->and($e->errors['lines'])->toEqual([
            ['product_id' => $a->id, 'sku' => $a->sku, 'requested' => 10, 'available' => 3],
            ['product_id' => $c->id, 'sku' => $c->sku, 'requested' => 3, 'available' => 0],
        ]);
    }

    expect(($this->level)($b))->toBe(['on_hand' => 10, 'reserved' => 0])->and(($this->level)($a)['reserved'])->toBe(1);
});

it('answers insufficient stock as a 409 problem', function () {
    expect(InsufficientStock::problemType()->status())->toBe(409);
});

it('refuses a product the warehouse has no row for', function () {
    ($this->reserve)([999_999 => 1]);
})->throws(ValidationException::class);

it('releases what was reserved, and lets it be reserved again', function () {
    $p = ($this->product)(5);
    ($this->reserve)([$p->id => 5]);
    ($this->release)([$p->id => 2]);
    expect(($this->level)($p))->toBe(['on_hand' => 5, 'reserved' => 3]);

    ($this->reserve)([$p->id => 2]);
    expect(($this->level)($p)['reserved'])->toBe(5);
});

it('releases in that warehouse only', function () {
    $p = ($this->product)(5);
    app(PostStockMovement::class)->handle($p->id, $this->other->id, 5, MovementType::Receipt, $this->admin);
    ($this->reserve)([$p->id => 2]);
    DB::transaction(fn () => app(ReserveStock::class)->handle($this->other->id, [$p->id => 2]));
    ($this->release)([$p->id => 2]);

    expect(($this->level)($p)['reserved'])->toBe(0)->and(($this->level)($p, $this->other)['reserved'])->toBe(2);
});

it('never releases more than is reserved, and then changes nothing', function () {
    [$a, $b] = [($this->product)(5), ($this->product)(5)];
    ($this->reserve)([$a->id => 2, $b->id => 2]);

    expect(fn () => ($this->release)([$a->id => 2, $b->id => 3]))->toThrow(LogicException::class);
    expect(($this->level)($a)['reserved'])->toBe(2)->and(($this->level)($b)['reserved'])->toBe(2);
});

it('refuses a quantity below 1', function (string $action, int $qty) {
    $p = ($this->product)(5);
    ($this->reserve)([$p->id => 2]);

    expect(fn () => ($this->{$action})([$p->id => $qty]))->toThrow(LogicException::class);
    expect(($this->level)($p)['reserved'])->toBe(2);
})->with(['reserve', 'release'])->with([0, -1]);

it('looks again under the lock when stock arrives just after a refusal', function () {
    $p = ($this->product)(0);
    $arrived = false;
    DB::listen(function ($query) use ($p, &$arrived): void {
        if (! $arrived && str_starts_with($query->sql, 'update') && str_contains($query->sql, 'on_hand - reserved')) {
            $arrived = true;
            app(PostStockMovement::class)->handle($p->id, $this->wh->id, 5, MovementType::Receipt, $this->admin);
        }
    });

    ($this->reserve)([$p->id => 5]);
    expect($arrived)->toBeTrue()->and(($this->level)($p))->toBe(['on_hand' => 5, 'reserved' => 5]);
});
