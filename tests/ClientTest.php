<?php

declare(strict_types=1);

use Osiramhe\PayPal\Exception\ApiException;
use Osiramhe\PayPal\Exception\TransportException;

test('client repeats a timed-out payment with the same request ID and body', function (): void {
    $transport = new FakeTransport([new TransportException('timeout'), json(500, []), json(201, ['id' => 'A1'])]);
    same(['id' => 'A1'], client($transport)->post('/v2/x', '{"a":1}', 'order-key'));
    same(3, count($transport->sent));
    foreach ($transport->sent as $sent) {
        same('order-key', $sent['headers']['PayPal-Request-Id']);
        same('{"a":1}', $sent['body']);
    }
});

test('client gives up after three attempts', function (): void {
    $transport = new FakeTransport(array_fill(0, 3, new TransportException('timeout')));
    throws(TransportException::class, fn () => client($transport)->post('/v2/x', '{}', 'key'));
    same(3, count($transport->sent));
});

test('client never repeats a POST without a request ID', function (): void {
    $transport = new FakeTransport([new TransportException('timeout')]);
    throws(TransportException::class, fn () => client($transport)->post('/v2/x', '{}'));
    same(1, count($transport->sent));
});

test('client does not repeat a refused request', function (): void {
    $transport = new FakeTransport([json(422, [
        'name' => 'UNPROCESSABLE_ENTITY',
        'debug_id' => 'abc',
        'details' => [['issue' => 'INSTRUMENT_DECLINED', 'description' => 'Declined.']],
    ])]);
    $error = throws(ApiException::class, fn () => client($transport)->post('/v2/x', '{}', 'key'));
    same('INSTRUMENT_DECLINED', $error->issue);
    same('abc', $error->debugId);
    same(1, count($transport->sent));
});

test('client renews a rejected token once', function (): void {
    $transport = new FakeTransport([json(401, []), tokenResponse('fresh'), json(200, ['ok' => true])]);
    same(['ok' => true], client($transport)->get('/v2/x'));
    same('Bearer fresh', $transport->sent[2]['headers']['Authorization']);

    $transport = new FakeTransport([json(401, []), tokenResponse(), json(401, [])]);
    throws(ApiException::class, fn () => client($transport)->get('/v2/x'));
});
