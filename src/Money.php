<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

use InvalidArgumentException;

/** An amount kept as a decimal string, so no float rounding can change a price. */
final class Money
{
    private const WHOLE_UNIT_CURRENCIES = ['HUF', 'JPY', 'TWD'];

    private function __construct(
        public readonly string $value,
        public readonly string $currency,
    ) {
    }

    public static function of(string $value, string $currency): self
    {
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new InvalidArgumentException('Currency must be a three-letter code such as USD.');
        }
        if (preg_match('/^(0|[1-9]\d{0,8})(?:\.(\d{1,2}))?$/D', $value, $parts) !== 1) {
            throw new InvalidArgumentException('Amount must be a decimal string such as "10.50".');
        }

        $cents = str_pad($parts[2] ?? '', 2, '0');
        if ($parts[1] === '0' && $cents === '00') {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if (in_array($currency, self::WHOLE_UNIT_CURRENCIES, true)) {
            if ($cents !== '00') {
                throw new InvalidArgumentException("{$currency} amounts cannot have decimals.");
            }

            return new self($parts[1], $currency);
        }

        return new self("{$parts[1]}.{$cents}", $currency);
    }

    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || !is_string($input['value'] ?? null) || !is_string($input['currency'] ?? null)) {
            throw new InvalidArgumentException('Amount needs "value" and "currency", both as strings.');
        }

        return self::of($input['value'], $input['currency']);
    }

    /** @return array{currency_code: string, value: string} */
    public function toPayPal(): array
    {
        return ['currency_code' => $this->currency, 'value' => $this->value];
    }
}
