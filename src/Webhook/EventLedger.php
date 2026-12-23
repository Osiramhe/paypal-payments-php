<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Webhook;

use RuntimeException;

/**
 * Makes sure each event is handled once, although PayPal may deliver it several times.
 *
 * An event is marked done only after its handler returns. If the handler throws or the process
 * dies, the lock is released with nothing written, and the next delivery tries again.
 */
final class EventLedger
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @param callable(): void $handler
     *
     * @return bool false when the event had already been handled
     */
    public function once(string $eventId, callable $handler): bool
    {
        $file = @fopen($this->directory . '/event-' . hash('sha256', $eventId), 'c+');
        if ($file === false) {
            throw new RuntimeException('The event ledger is not writable.');
        }

        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                throw new EventBusy('This event is already being handled.');
            }
            if (stream_get_contents($file) !== '') {
                return false;
            }

            $handler();

            if (fwrite($file, 'done') !== 4 || !fflush($file)) {
                throw new RuntimeException('The event ledger could not be updated.');
            }

            return true;
        } finally {
            fclose($file);
        }
    }
}
