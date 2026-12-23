<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Http;

use Osiramhe\PayPal\Exception\TransportException;

interface Transport
{
    /**
     * @param array<string, string> $headers
     *
     * @throws TransportException when no response arrives
     */
    public function send(string $method, string $url, array $headers, ?string $body = null): Response;
}
