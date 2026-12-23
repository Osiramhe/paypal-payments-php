<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Api;

use InvalidArgumentException;
use Osiramhe\PayPal\Exception\ApiException;
use Osiramhe\PayPal\Exception\TransportException;
use Osiramhe\PayPal\Money;
use Osiramhe\PayPal\Orders;
use Osiramhe\PayPal\Refunds;
use Osiramhe\PayPal\Webhook\EventBusy;
use Osiramhe\PayPal\Webhook\EventHandler;
use Osiramhe\PayPal\Webhook\EventLedger;
use Osiramhe\PayPal\Webhook\SignatureVerifier;
use Throwable;

/** The service's own HTTP API. */
final class Application
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly Orders $orders,
        private readonly Refunds $refunds,
        private readonly SignatureVerifier $verifier,
        private readonly EventLedger $ledger,
        private readonly EventHandler $handler,
    ) {
    }

    public function handle(Request $request): Reply
    {
        try {
            return $this->route($request);
        } catch (InvalidArgumentException $exception) {
            return Reply::error(422, 'invalid_request', $exception->getMessage());
        } catch (ApiException $exception) {
            return $this->paypalError($exception);
        } catch (TransportException $exception) {
            error_log($exception->getMessage());

            return Reply::error(
                504,
                'outcome_unknown',
                'PayPal did not answer. Repeat the request with the same Idempotency-Key.',
            );
        } catch (EventBusy $exception) {
            return Reply::error(503, 'event_busy', $exception->getMessage());
        } catch (Throwable $exception) {
            error_log((string) $exception);

            return Reply::error(500, 'internal_error', 'Something went wrong.');
        }
    }

    private function route(Request $request): Reply
    {
        $route = "{$request->method} {$request->path}";

        if ($route === 'GET /health') {
            return new Reply(200, ['status' => 'ok']);
        }

        // PayPal cannot send our API key. Its webhooks are checked by signature instead.
        if ($route === 'POST /webhooks/paypal') {
            return $this->webhook($request);
        }

        if (!hash_equals($this->apiKey, $request->header('X-Api-Key'))) {
            return Reply::error(401, 'unauthorized', 'A valid X-Api-Key header is required.');
        }

        if ($route === 'POST /orders') {
            return $this->createOrder($request);
        }
        if (preg_match('#^GET /orders/([^/]+)$#D', $route, $match) === 1) {
            return new Reply(200, $this->orders->find($match[1]));
        }
        if (preg_match('#^POST /orders/([^/]+)/capture$#D', $route, $match) === 1) {
            return new Reply(200, $this->orders->capture($match[1], $this->requestId('capture', $request)));
        }
        if (preg_match('#^POST /captures/([^/]+)/refunds$#D', $route, $match) === 1) {
            $input = $request->json();
            // A misspelled "amount" must not turn a partial refund into a full one.
            if (array_diff(array_keys($input), ['amount']) !== []) {
                throw new InvalidArgumentException('A refund takes only "amount". Leave it out to refund everything.');
            }
            $amount = array_key_exists('amount', $input) ? Money::fromInput($input['amount']) : null;

            return new Reply(201, $this->refunds->create($match[1], $amount, $this->requestId('refund', $request)));
        }

        return Reply::error(404, 'not_found', 'There is nothing at this address.');
    }

    private function createOrder(Request $request): Reply
    {
        $input = $request->json();
        $reference = $input['reference'] ?? null;
        if (!is_string($reference) || preg_match('/^[\x21-\x7E]{1,127}$/D', $reference) !== 1) {
            throw new InvalidArgumentException('"reference" must be 1 to 127 characters without spaces.');
        }

        return new Reply(201, $this->orders->create(
            Money::fromInput($input['amount'] ?? null),
            $reference,
            $this->url($input, 'return_url'),
            $this->url($input, 'cancel_url'),
            $this->requestId('order', $request),
        ));
    }

    private function webhook(Request $request): Reply
    {
        if (!$this->verifier->isGenuine($request->headers, $request->body)) {
            return Reply::error(400, 'invalid_signature', 'This webhook could not be verified.');
        }

        $event = $request->json();
        if (!is_string($event['id'] ?? null) || $event['id'] === '') {
            throw new InvalidArgumentException('The event has no ID.');
        }
        $handled = $this->ledger->once($event['id'], fn () => $this->handler->handle($event));

        return new Reply(200, ['status' => $handled ? 'handled' : 'duplicate']);
    }

    /** The caller picks the key, so a retry from the caller's side is recognised as well. */
    private function requestId(string $action, Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $key) !== 1) {
            throw new InvalidArgumentException(
                'An Idempotency-Key header of 8 to 64 letters, digits, dashes or underscores is required.',
            );
        }

        return "{$action}-{$key}";
    }

    /** @param array<mixed> $input */
    private function url(array $input, string $field): string
    {
        $url = $input[$field] ?? null;
        if (
            !is_string($url)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('#^https?://#i', $url) !== 1
        ) {
            throw new InvalidArgumentException("\"{$field}\" must be a full http or https URL.");
        }

        return $url;
    }

    private function paypalError(ApiException $exception): Reply
    {
        error_log("PayPal error {$exception->status} {$exception->errorName} debug_id={$exception->debugId}");

        // A 401 or 403 from PayPal is about this service's credentials, not about the caller's.
        $callerCanFix = in_array($exception->status, [400, 404, 409, 422, 429], true);

        return Reply::error(
            $callerCanFix ? $exception->status : 502,
            'paypal_error',
            $callerCanFix ? $exception->getMessage() : 'PayPal could not process the request.',
            ['name' => $exception->errorName, 'issue' => $exception->issue, 'debug_id' => $exception->debugId],
        );
    }
}
