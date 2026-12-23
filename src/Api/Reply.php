<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Api;

final class Reply
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly int $status,
        public readonly array $data,
    ) {
    }

    /** @param array<string, mixed> $extra */
    public static function error(int $status, string $code, string $message, array $extra = []): self
    {
        return new self($status, ['error' => ['code' => $code, 'message' => $message] + $extra]);
    }

    public function emit(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($this->data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
