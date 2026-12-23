<?php

declare(strict_types=1);

namespace Osiramhe\PayPal\Http;

use Osiramhe\PayPal\Exception\TransportException;

final class CurlTransport implements Transport
{
    public function __construct(
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 30,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body = null): Response
    {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $received = [];
        $handle = curl_init($url);
        if ($handle === false) {
            throw new TransportException('Could not start the request.');
        }

        // Redirects are not followed: the credentials must only ever reach the host we chose.
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_HEADERFUNCTION => static function ($_, string $line) use (&$received): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($handle);
        if (!is_string($result)) {
            throw new TransportException('No response from PayPal: ' . curl_error($handle));
        }

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $result, $received);
    }
}
