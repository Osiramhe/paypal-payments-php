<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Http;

final class Response
{
    /** @param array<string, string> $headers Names in lower case */
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        private readonly array $headers = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @return array<mixed>|null */
    public function json(): ?array
    {
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : null;
    }
}
