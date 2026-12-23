<?php

declare(strict_types=1);

use Osiramhe\PayPal\Auth\AccessToken;
use Osiramhe\PayPal\Auth\TokenCache;
use Osiramhe\PayPal\Auth\TokenProvider;
use Osiramhe\PayPal\Config;
use Osiramhe\PayPal\Environment;
use Osiramhe\PayPal\Http\Response;
use Osiramhe\PayPal\Http\Transport;
use Osiramhe\PayPal\PayPalClient;

final class Tests
{
    /** @var array<string, Closure> */
    public static array $all = [];
}

function test(string $name, Closure $body): void
{
    Tests::$all[$name] = $body;
}

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true));
    }
}

function throws(string $class, Closure $body): Throwable
{
    try {
        $body();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return $exception;
        }
        throw $exception;
    }
    throw new RuntimeException("Expected {$class}, but nothing was thrown");
}

/** Answers from a prepared list and remembers what was sent. */
final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $sent = [];

    /** @param list<Response|Throwable> $answers */
    public function __construct(private array $answers)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body = null): Response
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body');
        $answer = array_shift($this->answers) ?? throw new LogicException("Unexpected request: {$method} {$url}");

        return $answer instanceof Throwable ? throw $answer : $answer;
    }
}

final class MemoryTokenCache implements TokenCache
{
    /** @var array<string, AccessToken> */
    public array $tokens = [];

    public function get(string $key): ?AccessToken
    {
        return $this->tokens[$key] ?? null;
    }

    public function put(string $key, AccessToken $token): void
    {
        $this->tokens[$key] = $token;
    }

    public function forget(string $key): void
    {
        unset($this->tokens[$key]);
    }
}

function json(int $status, array $data): Response
{
    return new Response($status, json_encode($data, JSON_THROW_ON_ERROR));
}

function tokenResponse(string $token = 'token-1'): Response
{
    return json(200, ['access_token' => $token, 'expires_in' => 32400]);
}

function config(): Config
{
    return new Config(Environment::Sandbox, 'client', 'secret', 'WEBHOOK1', str_repeat('k', 32));
}

/** A client that already holds a token, so tests only list the answers they care about. */
function client(FakeTransport $transport): PayPalClient
{
    $cache = new MemoryTokenCache();
    $cache->put('sandbox:client', new AccessToken('cached-token', time() + 3600));

    return new PayPalClient(
        Environment::Sandbox,
        $transport,
        new TokenProvider(config(), $transport, $cache),
        static function (int $milliseconds): void {
        },
    );
}

function temporaryDirectory(): string
{
    $directory = sys_get_temp_dir() . '/paypal-tests-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700);
    register_shutdown_function(static function () use ($directory): void {
        array_map('unlink', glob($directory . '/*') ?: []);
        rmdir($directory);
    });

    return $directory;
}
