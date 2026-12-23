<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

enum Environment: string
{
    case Sandbox = 'sandbox';
    case Live = 'live';

    public function baseUrl(): string
    {
        return match ($this) {
            self::Sandbox => 'https://api-m.sandbox.paypal.com',
            self::Live => 'https://api-m.paypal.com',
        };
    }
}
