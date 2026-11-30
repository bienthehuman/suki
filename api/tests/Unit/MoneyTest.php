<?php

declare(strict_types=1);

use App\Domain\Money;

it('adds, subtracts, multiplies and compares exactly', function () {
    $a = Money::centavos(10);
    expect($a->plus(Money::centavos(20))->centavos)->toBe(30)
        ->and($a->minus(Money::centavos(25))->centavos)->toBe(-15)
        ->and(Money::centavos(1_999)->times(3)->centavos)->toBe(5_997)
        ->and($a->equals(Money::centavos(10)))->toBeTrue()
        ->and($a->greaterThan(Money::centavos(10)))->toBeFalse()
        ->and($a->greaterThan(Money::zero()))->toBeTrue()
        ->and($a->centavos)->toBe(10);
});

it('formats amounts', fn (int $centavos, string $text) => expect(Money::centavos($centavos)->format())->toBe($text))->with([
    [0, '₱0.00'], [5, '₱0.05'], [-5, '-₱0.05'], [99_999, '₱999.99'], [123_450, '₱1,234.50'],
    [-100_000_000, '-₱1,000,000.00'], [PHP_INT_MAX, '₱92,233,720,368,547,758.07'], [PHP_INT_MIN, '-₱92,233,720,368,547,758.08'],
]);

it('fails instead of losing precision on overflow', fn (Closure $f) => expect($f)->toThrow(OverflowException::class))->with([
    'plus' => [fn () => Money::centavos(PHP_INT_MAX)->plus(Money::centavos(1))],
    'minus' => [fn () => Money::centavos(PHP_INT_MIN)->minus(Money::centavos(1))],
    'times' => [fn () => Money::centavos(PHP_INT_MAX)->times(2)],
]);

it('reads database integers and digit strings, and nothing else', function () {
    expect(Money::fromDatabase(1_234)->centavos)->toBe(1_234)->and(Money::fromDatabase('-1234')->centavos)->toBe(-1_234);

    foreach ([12.5, 12.0, '12.5', '1e3', '', 'abc', null, true, '9223372036854775808'] as $bad) {
        expect(fn () => Money::fromDatabase($bad))->toThrow(InvalidArgumentException::class);
    }
});

it('serialises to the API shape', fn () => expect(json_encode(Money::centavos(123_450), JSON_UNESCAPED_UNICODE))->toBe('{"amount":123450,"formatted":"₱1,234.50"}'));
