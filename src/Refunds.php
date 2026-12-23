<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

/** Refunds of captured payments, Payments API v2. */
final class Refunds
{
    public function __construct(private readonly PayPalClient $client)
    {
    }

    /**
     * Refunds the whole capture when no amount is given.
     *
     * @return array<string, mixed>
     */
    public function create(string $captureId, ?Money $amount, string $requestId): array
    {
        $body = $amount === null ? '{}' : json_encode(['amount' => $amount->toPayPal()], JSON_THROW_ON_ERROR);
        $path = '/v2/payments/captures/' . ResourceId::check($captureId) . '/refund';
        $refund = $this->client->post($path, $body, $requestId);

        return [
            'id' => $refund['id'] ?? null,
            'status' => $refund['status'] ?? null,
            'amount' => [
                'value' => $refund['amount']['value'] ?? null,
                'currency' => $refund['amount']['currency_code'] ?? null,
            ],
        ];
    }
}
