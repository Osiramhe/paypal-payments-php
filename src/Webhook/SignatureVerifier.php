<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Webhook;

use Osiramhe\PayPal\PayPalClient;

/** Asks PayPal whether it really sent a webhook. */
final class SignatureVerifier
{
    private const FIELDS = [
        'auth_algo' => 'paypal-auth-algo',
        'cert_url' => 'paypal-cert-url',
        'transmission_id' => 'paypal-transmission-id',
        'transmission_sig' => 'paypal-transmission-sig',
        'transmission_time' => 'paypal-transmission-time',
    ];

    public function __construct(
        private readonly PayPalClient $client,
        private readonly string $webhookId,
    ) {
    }

    /** @param array<string, string> $headers Names in lower case */
    public function isGenuine(array $headers, string $rawBody): bool
    {
        $fields = ['webhook_id' => $this->webhookId];
        foreach (self::FIELDS as $field => $header) {
            if (($headers[$header] ?? '') === '') {
                return false;
            }
            $fields[$field] = $headers[$header];
        }
        if (!is_array(json_decode($rawBody, true))) {
            return false;
        }

        // The event goes back byte for byte. Decoding and encoding it again would break the signature.
        $json = substr(json_encode($fields, JSON_THROW_ON_ERROR), 0, -1) . ',"webhook_event":' . $rawBody . '}';
        $result = $this->client->post('/v1/notifications/verify-webhook-signature', $json);

        return ($result['verification_status'] ?? null) === 'SUCCESS';
    }
}
