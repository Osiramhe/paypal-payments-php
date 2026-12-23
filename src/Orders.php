<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

/** Orders API v2. */
final class Orders
{
    public function __construct(private readonly PayPalClient $client)
    {
    }

    /** @return array<string, mixed> */
    public function create(
        Money $amount,
        string $reference,
        string $returnUrl,
        string $cancelUrl,
        string $requestId,
    ): array {
        $order = $this->client->post('/v2/checkout/orders', json_encode([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $reference,
                'amount' => $amount->toPayPal(),
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'user_action' => 'PAY_NOW',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ]]],
        ], JSON_THROW_ON_ERROR), $requestId);

        return $this->summarise($order);
    }

    /** @return array<string, mixed> */
    public function find(string $orderId): array
    {
        return $this->summarise($this->client->get('/v2/checkout/orders/' . ResourceId::check($orderId)));
    }

    /** @return array<string, mixed> */
    public function capture(string $orderId, string $requestId): array
    {
        $path = '/v2/checkout/orders/' . ResourceId::check($orderId) . '/capture';

        return $this->summarise($this->client->post($path, '{}', $requestId));
    }

    /**
     * An order can be COMPLETED while its capture is still PENDING or was DECLINED, so "paid"
     * looks at the captures and not at the order status.
     *
     * @param array<mixed> $order
     *
     * @return array<string, mixed>
     */
    private function summarise(array $order): array
    {
        $captures = [];
        foreach ($order['purchase_units'] ?? [] as $unit) {
            foreach ($unit['payments']['captures'] ?? [] as $capture) {
                $captures[] = [
                    'id' => $capture['id'] ?? null,
                    'status' => $capture['status'] ?? null,
                    'reason' => $capture['status_details']['reason'] ?? null,
                    'amount' => [
                        'value' => $capture['amount']['value'] ?? null,
                        'currency' => $capture['amount']['currency_code'] ?? null,
                    ],
                ];
            }
        }

        $approvalUrl = null;
        foreach ($order['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) {
                $approvalUrl = $link['href'] ?? null;
                break;
            }
        }

        $unpaid = array_filter($captures, static fn (array $capture): bool => $capture['status'] !== 'COMPLETED');

        return [
            'id' => $order['id'] ?? null,
            'status' => $order['status'] ?? null,
            'paid' => $captures !== [] && $unpaid === [],
            'reference' => $order['purchase_units'][0]['custom_id'] ?? null,
            'approval_url' => $approvalUrl,
            'captures' => $captures,
        ];
    }
}
