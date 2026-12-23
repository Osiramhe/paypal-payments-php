<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Exception;

/** No usable answer came back, so the outcome of the request is unknown. */
final class TransportException extends PayPalException
{
}
