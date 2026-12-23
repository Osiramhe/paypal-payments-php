<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Api;

use InvalidArgumentException;

final class Request
{
    /** @param array<string, string> $headers Names in lower case */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers = [],
        public readonly string $body = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (str_starts_with((string) $name, 'HTTP_') && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr((string) $name, 5)))] = $value;
            }
        }

        // Works at the root of a domain and in a subfolder, as on a default XAMPP install.
        $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }

        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            '/' . trim($path, '/'),
            $headers,
            (string) file_get_contents('php://input'),
        );
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /** @return array<mixed> */
    public function json(): array
    {
        if (trim($this->body) === '') {
            return [];
        }
        $data = json_decode($this->body, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('The request body is not valid JSON.');
        }

        return $data;
    }
}
