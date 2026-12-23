<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Auth;

final class AccessToken
{
    private const EXPIRY_MARGIN = 60;

    public function __construct(
        #[\SensitiveParameter] public readonly string $value,
        public readonly int $expiresAt,
    ) {
    }

    /** Counts as expired a minute early, so it cannot lapse halfway through a request. */
    public function isUsable(int $now): bool
    {
        return $this->expiresAt - self::EXPIRY_MARGIN > $now;
    }
}
