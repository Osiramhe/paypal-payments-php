<?php

declare(strict_types=1);

use Osiramhe\PayPal\Auth\AccessToken;
use Osiramhe\PayPal\Auth\FileTokenCache;
use Osiramhe\PayPal\Auth\TokenProvider;
use Osiramhe\PayPal\Exception\ApiException;

test('token is requested once and then reused', function (): void {
    $transport = new FakeTransport([tokenResponse()]);
    $tokens = new TokenProvider(config(), $transport, new MemoryTokenCache());
    same('token-1', $tokens->token());
    same('token-1', $tokens->token());
    same(1, count($transport->sent));
    same('Basic ' . base64_encode('client:secret'), $transport->sent[0]['headers']['Authorization']);
});

test('token is renewed shortly before it expires', function (): void {
    $now = 1000;
    $transport = new FakeTransport([tokenResponse('first'), tokenResponse('second')]);
    $tokens = new TokenProvider(config(), $transport, new MemoryTokenCache(), function () use (&$now): int {
        return $now;
    });
    same('first', $tokens->token());
    $now += 32400 - 30;
    same('second', $tokens->token());
});

test('wrong credentials surface as an API error', function (): void {
    $transport = new FakeTransport([json(401, ['error' => 'invalid_client', 'error_description' => 'Nope'])]);
    $tokens = new TokenProvider(config(), $transport, new MemoryTokenCache());
    same('invalid_client', throws(ApiException::class, fn () => $tokens->token())->errorName);
});

test('file cache keeps, replaces and forgets a token', function (): void {
    $directory = temporaryDirectory();
    $cache = new FileTokenCache($directory);
    same(null, $cache->get('key'));
    $cache->put('key', new AccessToken('one', 100));
    $cache->put('key', new AccessToken('two', 200));
    same('two', $cache->get('key')?->value);
    same(1, count(glob($directory . '/*') ?: []));
    $cache->forget('key');
    same(null, $cache->get('key'));
});
