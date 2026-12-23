<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Auth;

use Closure;
use Osiramhe\PayPal\Config;
use Osiramhe\PayPal\Exception\ApiException;
use Osiramhe\PayPal\Exception\TransportException;
use Osiramhe\PayPal\Http\Transport;

final class TokenProvider
{
    private readonly string $cacheKey;

    /** @var Closure(): int */
    private readonly Closure $clock;

    public function __construct(
        private readonly Config $config,
        private readonly Transport $transport,
        private readonly TokenCache $cache,
        ?Closure $clock = null,
    ) {
        $this->cacheKey = $config->environment->value . ':' . $config->clientId;
        $this->clock = $clock ?? time(...);
    }

    public function token(): string
    {
        $cached = $this->cache->get($this->cacheKey);
        if ($cached?->isUsable(($this->clock)())) {
            return $cached->value;
        }

        $token = $this->request();
        $this->cache->put($this->cacheKey, $token);

        return $token->value;
    }

    public function forget(): void
    {
        $this->cache->forget($this->cacheKey);
    }

    private function request(): AccessToken
    {
        $requestedAt = ($this->clock)();
        $response = $this->transport->send(
            'POST',
            $this->config->environment->baseUrl() . '/v1/oauth2/token',
            [
                'Authorization' => 'Basic ' . base64_encode("{$this->config->clientId}:{$this->config->clientSecret}"),
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ],
            'grant_type=client_credentials',
        );
        if (!$response->isSuccessful()) {
            throw ApiException::fromResponse($response);
        }

        $body = $response->json() ?? [];
        if (!is_string($body['access_token'] ?? null) || !is_numeric($body['expires_in'] ?? null)) {
            throw new TransportException('PayPal sent an access token response that could not be read.');
        }

        return new AccessToken($body['access_token'], $requestedAt + (int) $body['expires_in']);
    }
}
