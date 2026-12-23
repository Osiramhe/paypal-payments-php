<?php

declare(strict_types=1);

namespace Osiramhe\PayPal;

use InvalidArgumentException;

final class Config
{
    public function __construct(
        public readonly Environment $environment,
        public readonly string $clientId,
        #[\SensitiveParameter] public readonly string $clientSecret,
        public readonly string $webhookId,
        #[\SensitiveParameter] public readonly string $serviceApiKey,
    ) {
        if (strlen($serviceApiKey) < 32) {
            throw new InvalidArgumentException('SERVICE_API_KEY must be at least 32 characters.');
        }
    }

    /** @param array<string, string> $env */
    public static function fromArray(#[\SensitiveParameter] array $env): self
    {
        $required = static function (string $name) use ($env): string {
            $value = trim($env[$name] ?? '');
            if ($value === '') {
                throw new InvalidArgumentException("Missing setting: {$name}");
            }

            return $value;
        };

        $environment = Environment::tryFrom($required('PAYPAL_ENVIRONMENT'))
            ?? throw new InvalidArgumentException('PAYPAL_ENVIRONMENT must be "sandbox" or "live".');

        return new self(
            $environment,
            $required('PAYPAL_CLIENT_ID'),
            $required('PAYPAL_CLIENT_SECRET'),
            $required('PAYPAL_WEBHOOK_ID'),
            $required('SERVICE_API_KEY'),
        );
    }

    /** Reads the .env file if there is one. Real environment variables win over it. */
    public static function load(string $envFile): self
    {
        return self::fromArray(array_merge(self::parse($envFile), getenv()));
    }

    /** @return array<string, string> */
    private static function parse(string $envFile): array
    {
        if (!is_file($envFile)) {
            return [];
        }

        $values = [];
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$name, $value] = explode('=', $line, 2);
            $value = trim($value);
            if (preg_match('/^(["\'])(.*)\1$/', $value, $quoted) === 1) {
                $value = $quoted[2];
            }
            $values[trim($name)] = $value;
        }

        return $values;
    }
}
