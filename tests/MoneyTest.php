<?php

declare(strict_types=1);

use Osiramhe\PayPal\Money;

test('money always carries two decimals', function (): void {
    same('10.00', Money::of('10', 'USD')->value);
    same('10.50', Money::of('10.5', 'USD')->value);
    same('0.01', Money::of('0.01', 'GBP')->value);
});

test('money drops the decimals for whole-unit currencies', function (): void {
    same('1500', Money::of('1500', 'JPY')->value);
    same('1500', Money::of('1500.00', 'JPY')->value);
    throws(InvalidArgumentException::class, fn () => Money::of('1500.50', 'JPY'));
});

test('money refuses unusable amounts', function (): void {
    foreach (['0', '0.00', '-5', '1.234', '1,000', '01', '1e3', '', "5\n", ' 5'] as $value) {
        throws(InvalidArgumentException::class, fn () => Money::of($value, 'USD'));
    }
    throws(InvalidArgumentException::class, fn () => Money::of('5', 'usd'));
});

test('money refuses numbers that are not strings', function (): void {
    throws(InvalidArgumentException::class, fn () => Money::fromInput(['value' => 10.5, 'currency' => 'USD']));
    throws(InvalidArgumentException::class, fn () => Money::fromInput(null));
});
