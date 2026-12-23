<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Webhook;

/** The default handler. It records what happened and leaves out the buyer's details. */
final class LogHandler implements EventHandler
{
    public function handle(array $event): void
    {
        error_log('paypal webhook ' . json_encode([
            'event' => $event['id'] ?? null,
            'type' => $event['event_type'] ?? null,
            'resource' => $event['resource']['id'] ?? null,
            'status' => $event['resource']['status'] ?? null,
            'reference' => $event['resource']['custom_id'] ?? null,
        ]));
    }
}
