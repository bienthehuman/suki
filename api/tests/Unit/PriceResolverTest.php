<?php

declare(strict_types=1);

use App\Domain\Credit\CreditDecision;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Pricing\PriceResolver;

it('picks the highest tier the quantity reaches', function (int $qty, int $expected) {
    $tiers = [50 => Money::centavos(700), 1 => Money::centavos(900), 10 => Money::centavos(800)];

    expect(PriceResolver::unitPrice(Money::centavos(1_000), $tiers, $qty)->centavos)->toBe($expected);
})->with([[1, 900], [9, 900], [10, 800], [49, 800], [50, 700], [1_000, 700]]);

it('uses the base price below the first tier, or with no tiers', function () {
    $base = Money::centavos(1_000);

    expect(PriceResolver::unitPrice($base, [10 => Money::centavos(800)], 9)->centavos)->toBe(1_000)
        ->and(PriceResolver::unitPrice($base, [], 9)->centavos)->toBe(1_000);
});

it('follows the list even when a tier is dearer, or free', function () {
    $tiers = [1 => Money::centavos(900), 10 => Money::centavos(1_200), 20 => Money::zero()];

    expect(PriceResolver::unitPrice(Money::centavos(1_000), $tiers, 10)->centavos)->toBe(1_200)
        ->and(PriceResolver::unitPrice(Money::centavos(1_000), $tiers, 20)->centavos)->toBe(0);
});

it('has no price for less than one unit', function (int $qty) {
    PriceResolver::unitPrice(Money::centavos(1_000), [], $qty);
})->with([0, -1])->throws(InvalidArgumentException::class);

it('approves up to the limit exactly, and never on hold', function (int $limit, int $exposure, int $order, bool $hold, OrderStatus $expected) {
    $decision = CreditDecision::make(Money::centavos($limit), Money::centavos($exposure), Money::centavos($order), $hold);

    expect($decision->status)->toBe($expected)->and($decision->exposure->centavos)->toBe($exposure);
})->with([
    'room to spare' => [1_000, 0, 999, false, OrderStatus::Approved],
    'exactly the limit' => [1_000, 400, 600, false, OrderStatus::Approved],
    'one centavo over' => [1_000, 400, 601, false, OrderStatus::PendingApproval],
    'already over' => [1_000, 1_200, 1, false, OrderStatus::PendingApproval],
    'no credit' => [0, 0, 1, false, OrderStatus::PendingApproval],
    'a free order, no credit' => [0, 0, 0, false, OrderStatus::Approved],
    'on hold' => [1_000, 0, 1, true, OrderStatus::PendingApproval],
]);
