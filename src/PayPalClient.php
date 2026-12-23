<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

use Closure;
use Osiramhe\PayPal\Auth\TokenProvider;
use Osiramhe\PayPal\Exception\ApiException;
use Osiramhe\PayPal\Exception\TransportException;
use Osiramhe\PayPal\Http\Response;
use Osiramhe\PayPal\Http\Transport;

/**
 * Sends authenticated requests to PayPal.
 *
 * A timeout does not say whether PayPal took the payment. Every retry therefore repeats the
 * same PayPal-Request-Id and body, which PayPal answers without doing the work twice. A POST
 * that has no request ID is never retried.
 */
final class PayPalClient
{
    private const MAX_ATTEMPTS = 3;

    /** @var Closure(int): void */
    private readonly Closure $sleep;

    public function __construct(
        private readonly Environment $environment,
        private readonly Transport $transport,
        private readonly TokenProvider $tokens,
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $milliseconds): void {
            usleep($milliseconds * 1000);
        };
    }

    /** @return array<mixed> */
    public function get(string $path): array
    {
        return $this->send('GET', $path, null, null);
    }

    /** @return array<mixed> */
    public function post(string $path, string $json, ?string $requestId = null): array
    {
        return $this->send('POST', $path, $json, $requestId);
    }

    /** @return array<mixed> */
    private function send(string $method, string $path, ?string $json, ?string $requestId): array
    {
        $canRepeat = $method === 'GET' || $requestId !== null;
        $tokenRenewed = false;

        for ($attempt = 1; ; $attempt++) {
            $mayRetry = $canRepeat && $attempt < self::MAX_ATTEMPTS;

            try {
                $response = $this->transport->send(
                    $method,
                    $this->environment->baseUrl() . $path,
                    $this->headers($json, $requestId),
                    $json,
                );
            } catch (TransportException $exception) {
                if (!$mayRetry) {
                    throw $exception;
                }
                $this->pause($attempt);
                continue;
            }

            if ($response->isSuccessful()) {
                return $this->decode($response);
            }

            // A rejected token means the request was not processed, so one repeat is always safe.
            if ($response->status === 401 && !$tokenRenewed) {
                $tokenRenewed = true;
                $this->tokens->forget();
                $attempt--;
                continue;
            }

            if ($mayRetry && ($response->status === 429 || $response->status >= 500)) {
                $this->pause($attempt);
                continue;
            }

            throw ApiException::fromResponse($response);
        }
    }

    /** @return array<string, string> */
    private function headers(?string $json, ?string $requestId): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->tokens->token(),
            'Accept' => 'application/json',
        ];
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $headers['Prefer'] = 'return=representation';
        }
        if ($requestId !== null) {
            $headers['PayPal-Request-Id'] = $requestId;
        }

        return $headers;
    }

    /** @return array<mixed> */
    private function decode(Response $response): array
    {
        return $response->json()
            ?? throw new TransportException('PayPal sent a response that could not be read.');
    }

    private function pause(int $attempt): void
    {
        ($this->sleep)(250 * 2 ** ($attempt - 1) + random_int(0, 100));
    }
}
