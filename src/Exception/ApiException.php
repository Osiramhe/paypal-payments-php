<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Exception;

use Osiramhe\PayPal\Http\Response;

/** PayPal answered with an error. */
final class ApiException extends PayPalException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorName,
        public readonly ?string $issue,
        public readonly ?string $debugId,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response): self
    {
        $body = $response->json() ?? [];
        $text = static fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;

        return new self(
            $response->status,
            $text($body['name'] ?? null) ?? $text($body['error'] ?? null) ?? 'UNKNOWN_ERROR',
            $text($body['details'][0]['issue'] ?? null),
            $text($body['debug_id'] ?? null) ?? $response->header('paypal-debug-id'),
            $text($body['details'][0]['description'] ?? null)
                ?? $text($body['message'] ?? null)
                ?? $text($body['error_description'] ?? null)
                ?? "PayPal returned HTTP {$response->status}.",
        );
    }
}
