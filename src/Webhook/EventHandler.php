<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Webhook;

/** Implement this to update your shop when PayPal reports something. */
interface EventHandler
{
    /** @param array<mixed> $event A verified webhook event */
    public function handle(array $event): void;
}
