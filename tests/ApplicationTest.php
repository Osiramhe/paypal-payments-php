<?php

declare(strict_types=1);

use Osiramhe\PayPal\Api\Application;
use Osiramhe\PayPal\Api\Reply;
use Osiramhe\PayPal\Api\Request;
use Osiramhe\PayPal\Exception\TransportException;
use Osiramhe\PayPal\Orders;
use Osiramhe\PayPal\Refunds;
use Osiramhe\PayPal\Webhook\EventLedger;
use Osiramhe\PayPal\Webhook\LogHandler;
use Osiramhe\PayPal\Webhook\SignatureVerifier;

$call = static function (FakeTransport $transport, string $method, string $path, string $body = '', array $headers = []): Reply {
    $client = client($transport);
    $application = new Application(
        str_repeat('k', 32),
        new Orders($client),
        new Refunds($client),
        new SignatureVerifier($client, 'WEBHOOK1'),
        new EventLedger(temporaryDirectory()),
        new LogHandler(),
    );
    $headers += ['x-api-key' => str_repeat('k', 32), 'idempotency-key' => 'checkout-0001'];

    return $application->handle(new Request($method, $path, $headers, $body));
};

$order = json_encode([
    'amount' => ['value' => '25.00', 'currency' => 'USD'],
    'reference' => 'CART-7',
    'return_url' => 'https://shop.test/ok',
    'cancel_url' => 'https://shop.test/no',
]);

test('API needs the key, except for the health check', function () use ($call): void {
    same(401, $call(new FakeTransport([]), 'GET', '/orders/A1', '', ['x-api-key' => 'wrong'])->status);
    same(200, $call(new FakeTransport([]), 'GET', '/health', '', ['x-api-key' => ''])->status);
});

test('API creates an order and passes the idempotency key on', function () use ($call, $order): void {
    $transport = new FakeTransport([json(200, ['id' => 'A1', 'status' => 'PAYER_ACTION_REQUIRED'])]);
    same(201, $call($transport, 'POST', '/orders', $order)->status);
    same('order-checkout-0001', $transport->sent[0]['headers']['PayPal-Request-Id']);
});

test('API refuses a payment without an idempotency key', function () use ($call, $order): void {
    foreach (['/orders', '/orders/A1/capture', '/captures/C1/refunds'] as $path) {
        same(422, $call(new FakeTransport([]), 'POST', $path, $order, ['idempotency-key' => ''])->status);
    }
});

test('API refuses bad input before calling PayPal', function () use ($call): void {
    foreach (['', '{', '[]', '{"amount":{"value":5,"currency":"USD"},"reference":"a"}'] as $body) {
        same(422, $call(new FakeTransport([]), 'POST', '/orders', $body)->status);
    }
    same(422, $call(new FakeTransport([]), 'POST', '/captures/C1/refunds', '{"amount":null}')->status);
    same(404, $call(new FakeTransport([]), 'GET', '/nothing')->status);
});

test('API does not take a misspelled refund amount for a full refund', function () use ($call): void {
    $body = '{"ammount":{"value":"5.00","currency":"USD"}}';
    same(422, $call(new FakeTransport([]), 'POST', '/captures/C1/refunds', $body)->status);
});

test('API says so when the outcome is unknown', function () use ($call): void {
    $reply = $call(new FakeTransport(array_fill(0, 3, new TransportException('timeout'))), 'POST', '/orders/A1/capture');
    same(504, $reply->status);
    same('outcome_unknown', $reply->data['error']['code']);
});

test('API passes on a decline but hides a problem with its own credentials', function () use ($call): void {
    $declined = json(422, ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'INSTRUMENT_DECLINED']]]);
    $reply = $call(new FakeTransport([$declined]), 'POST', '/orders/A1/capture');
    same(422, $reply->status);
    same('INSTRUMENT_DECLINED', $reply->data['error']['issue']);

    $forbidden = json(403, ['name' => 'NOT_AUTHORIZED']);
    same(502, $call(new FakeTransport([$forbidden]), 'POST', '/orders/A1/capture')->status);
});

test('API handles a genuine webhook and refuses a forged one', function () use ($call): void {
    $signature = ['x-api-key' => ''];
    foreach (['auth-algo', 'cert-url', 'transmission-id', 'transmission-sig', 'transmission-time'] as $name) {
        $signature["paypal-{$name}"] = 'x';
    }
    $body = '{"id":"WH-1","event_type":"PAYMENT.CAPTURE.COMPLETED"}';

    $genuine = new FakeTransport([json(200, ['verification_status' => 'SUCCESS'])]);
    same(['status' => 'handled'], $call($genuine, 'POST', '/webhooks/paypal', $body, $signature)->data);

    $forged = new FakeTransport([json(200, ['verification_status' => 'FAILURE'])]);
    same(400, $call($forged, 'POST', '/webhooks/paypal', $body, $signature)->status);
});
