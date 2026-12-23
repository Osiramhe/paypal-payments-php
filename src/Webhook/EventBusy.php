<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Webhook;

use RuntimeException;

/** Another request is handling the same event right now. */
final class EventBusy extends RuntimeException
{
}
