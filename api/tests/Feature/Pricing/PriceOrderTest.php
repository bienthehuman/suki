<?php

declare(strict_types=1);

use App\Actions\Pricing\PriceOrder;
use App\Actions\Pricing\QuoteOrder;
use App\Actions\Pricing\ResolvePrices;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->list = PriceList::factory()->create();
    $this->customer = Customer::factory()->create(['price_list_id' => $this->list->id]);
    $this->product = fn (int $base): Product => Product::factory()->create(['base_price' => Money::centavos($base)]);
    $this->tier = fn (Product $p, int $min, int $price, ?PriceList $list = null) => PriceListItem::factory()->create(['price_list_id' => ($list ?? $this->list)->id, 'product_id' => $p->id, 'min_qty' => $min, 'unit_price' => Money::centavos($price)]);
    $this->price = fn (Customer $c, Product $p, int $qty): int => app(ResolvePrices::class)->handle($c, [$p->id => $qty])[$p->id]->centavos;
    $this->draft = function (array $lines): Order {
        $order = Order::factory()->create(['customer_id' => $this->customer->id]);
        foreach ($lines as $id => $qty) {
            OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $id, 'qty' => $qty]);
        }

        return $order;
    };
    $this->submit = function (Order $o, ?Customer $c = null): int {
        $quote = app(QuoteOrder::class)->handle($o, $c ?? $this->customer);
        app(PriceOrder::class)->handle($o, $quote);

        return $quote->total->centavos;
    };
    $this->stored = fn (Order $o): array => [$o->fresh()->total->centavos, $o->lines()->orderBy('id')->get()->map(fn (OrderLine $l) => [$l->unit_price->centavos, $l->line_total->centavos])->all()];
});

it("prices from the customer's own list, and falls back to the base price", function () {
    [$listed, $other] = [($this->product)(1_000), ($this->product)(500)];
    ($this->tier)($listed, 1, 900);
    ($this->tier)($listed, 10, 800);
    ($this->tier)($other, 1, 1, PriceList::factory()->create());

    expect(($this->price)($this->customer, $listed, 9))->toBe(900)->and(($this->price)($this->customer, $listed, 10))->toBe(800)
        ->and(($this->price)($this->customer, $other, 10))->toBe(500)
        ->and(($this->price)(Customer::factory()->create(), $listed, 10))->toBe(1_000);
});

it('ignores a price list that is not active', function () {
    $p = ($this->product)(1_000);
    ($this->tier)($p, 1, 900);
    $this->list->forceFill(['is_active' => false])->save();

    expect(($this->price)($this->customer, $p, 1))->toBe(1_000);
});

it('refuses a product that does not exist', function () {
    app(ResolvePrices::class)->handle($this->customer, [999_999 => 1]);
})->throws(ValidationException::class);

it('prices 2,200 lines, more than one SQL Server statement can take', function () {
    $products = Product::factory()->count(2_200)->create(['base_price' => Money::centavos(5)]);
    $prices = app(ResolvePrices::class)->handle($this->customer, array_fill_keys($products->modelKeys(), 1));

    expect($prices)->toHaveCount(2_200)->and(array_unique(array_map(fn (Money $m) => $m->centavos, $prices)))->toBe([$products[0]->id => 5]);
});

it('T4: keeps the prices an order was submitted with when the price list changes', function () {
    [$a, $b] = [($this->product)(1_000), ($this->product)(500)];
    $tier = ($this->tier)($a, 10, 800);
    $order = ($this->draft)([$a->id => 10, $b->id => 3]);

    expect(($this->submit)($order))->toBe(9_500);
    $order->update(['status' => OrderStatus::Approved]);
    $frozen = [9_500, [[800, 8_000], [500, 1_500]]];
    expect(($this->stored)($order))->toBe($frozen)->and($order->fresh()->subtotal->centavos)->toBe(9_500);

    $tier->update(['unit_price' => Money::centavos(1)]);
    ($this->tier)($a, 5, 2);
    $b->update(['base_price' => Money::centavos(3)]);
    $this->customer->update(['price_list_id' => null]);
    expect(($this->stored)($order))->toBe($frozen);

    $tier->delete();
    $this->list->forceFill(['is_active' => false])->save();
    expect(($this->stored)($order))->toBe($frozen);

    // And nothing prices it again by mistake.
    expect(fn () => ($this->submit)($order->fresh()))->toThrow(LogicException::class);
    expect(($this->stored)($order))->toBe($frozen);
});

it("refuses to price another customer's order, or an empty one", function () {
    $order = ($this->draft)([($this->product)(1_000)->id => 1]);

    expect(fn () => ($this->submit)($order, Customer::factory()->create()))->toThrow(LogicException::class)
        ->and(fn () => ($this->submit)(($this->draft)([])))->toThrow(LogicException::class);
});

it('quotes without writing anything', function () {
    $order = ($this->draft)([($this->product)(1_000)->id => 2]);

    expect(app(QuoteOrder::class)->handle($order, $this->customer)->total->centavos)->toBe(2_000)
        ->and($order->fresh()->total->centavos)->toBe(0)->and($order->lines()->first()->unit_price)->toBeNull();
});

it("refuses another order's quote, or lines added after it", function () {
    $p = ($this->product)(1_000);
    [$a, $b] = [($this->draft)([$p->id => 1]), ($this->draft)([$p->id => 1])];
    $quote = app(QuoteOrder::class)->handle($a, $this->customer);

    expect(fn () => app(PriceOrder::class)->handle($b, $quote))->toThrow(LogicException::class, 'own quote');

    OrderLine::factory()->create(['order_id' => $a->id]);
    expect(fn () => app(PriceOrder::class)->handle($a, $quote))->toThrow(LogicException::class, 'changed after');
});
