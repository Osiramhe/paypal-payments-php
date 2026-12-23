<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Auth;

interface TokenCache
{
    public function get(string $key): ?AccessToken;

    public function put(string $key, AccessToken $token): void;

    public function forget(string $key): void;
}
