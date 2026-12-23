<?php

declare(strict_types=1);

use Osiramhe\PayPal\Webhook\EventBusy;
use Osiramhe\PayPal\Webhook\EventLedger;
use Osiramhe\PayPal\Webhook\SignatureVerifier;

$headers = [
    'paypal-auth-algo' => 'SHA256withRSA',
    'paypal-cert-url' => 'https://api.paypal.com/cert',
    'paypal-transmission-id' => 'T1',
    'paypal-transmission-sig' => 'sig',
    'paypal-transmission-time' => '2026-01-01T00:00:00Z',
];

test('webhook body is passed to PayPal byte for byte', function () use ($headers): void {
    $body = '{ "id":"WH-1",  "amount": 10.00, "url":"https:\/\/x" }';
    $transport = new FakeTransport([json(200, ['verification_status' => 'SUCCESS'])]);
    same(true, (new SignatureVerifier(client($transport), 'WEBHOOK1'))->isGenuine($headers, $body));

    $sent = (string) $transport->sent[0]['body'];
    same(true, str_contains($sent, '"webhook_event":' . $body . '}'));
    same('WEBHOOK1', json_decode($sent, true)['webhook_id']);
});

test('webhook is refused when PayPal does not confirm it', function () use ($headers): void {
    $transport = new FakeTransport([json(200, ['verification_status' => 'FAILURE'])]);
    same(false, (new SignatureVerifier(client($transport), 'WEBHOOK1'))->isGenuine($headers, '{"id":"WH-1"}'));
});

test('webhook without signature headers or valid JSON is refused without asking PayPal', function () use ($headers): void {
    $transport = new FakeTransport([]);
    $verifier = new SignatureVerifier(client($transport), 'WEBHOOK1');
    same(false, $verifier->isGenuine([], '{"id":"WH-1"}'));
    same(false, $verifier->isGenuine($headers, '{},"webhook_id":"X"'));
    same(0, count($transport->sent));
});

test('event is handled once', function (): void {
    $ledger = new EventLedger(temporaryDirectory());
    $runs = 0;
    $handler = function () use (&$runs): void {
        $runs++;
    };
    same(true, $ledger->once('WH-1', $handler));
    same(false, $ledger->once('WH-1', $handler));
    same(true, $ledger->once('WH-2', $handler));
    same(2, $runs);
});

test('event is tried again after its handler fails', function (): void {
    $ledger = new EventLedger(temporaryDirectory());
    throws(DomainException::class, fn () => $ledger->once('WH-1', fn () => throw new DomainException('database down')));
    same(true, $ledger->once('WH-1', fn () => null));
});

test('event cannot be handled twice at the same moment', function (): void {
    $ledger = new EventLedger(temporaryDirectory());
    $ledger->once('WH-1', function () use ($ledger): void {
        throws(EventBusy::class, fn () => $ledger->once('WH-1', fn () => null));
    });
});
