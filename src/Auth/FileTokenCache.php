<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Auth;

/** Shares one access token between PHP requests instead of asking PayPal for a new one each time. */
final class FileTokenCache implements TokenCache
{
    public function __construct(private readonly string $directory)
    {
    }

    public function get(string $key): ?AccessToken
    {
        $file = $this->path($key);
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        if (!is_array($data) || !is_string($data['value'] ?? null) || !is_int($data['expires_at'] ?? null)) {
            return null;
        }

        return new AccessToken($data['value'], $data['expires_at']);
    }

    public function put(string $key, AccessToken $token): void
    {
        // Written to a private temporary file and renamed, so nobody reads a half-written token.
        $temporary = tempnam($this->directory, 'tok');
        if ($temporary === false) {
            return;
        }
        chmod($temporary, 0600);
        file_put_contents($temporary, json_encode(['value' => $token->value, 'expires_at' => $token->expiresAt]));
        if (!@rename($temporary, $this->path($key))) {
            @unlink($temporary);
        }
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    private function path(string $key): string
    {
        return $this->directory . '/token-' . hash('sha256', $key) . '.json';
    }
}
