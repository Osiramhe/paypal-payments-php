<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

use InvalidArgumentException;

/** Checks PayPal IDs before they go into a URL path. */
final class ResourceId
{
    public static function check(string $id): string
    {
        if (preg_match('/^[A-Z0-9]{1,36}$/D', $id) !== 1) {
            throw new InvalidArgumentException('That is not a valid PayPal ID.');
        }

        return $id;
    }
}
