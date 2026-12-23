<?php

declare(strict_types=1);

use Osiramhe\PayPal\Money;
use Osiramhe\PayPal\Orders;
use Osiramhe\PayPal\Refunds;

test('order is created and returns the approval link', function (): void {
    $transport = new FakeTransport([json(200, [
        'id' => 'ORDER1',
        'status' => 'PAYER_ACTION_REQUIRED',
        'links' => [['rel' => 'self', 'href' => 'https://a'], ['rel' => 'payer-action', 'href' => 'https://pay']],
    ])]);
    $order = (new Orders(client($transport)))
        ->create(Money::of('25', 'USD'), 'CART-7', 'https://shop.test/ok', 'https://shop.test/no', 'order-1');
    same('https://pay', $order['approval_url']);
    same(false, $order['paid']);

    $sent = json_decode((string) $transport->sent[0]['body'], true);
    same('CAPTURE', $sent['intent']);
    same(['currency_code' => 'USD', 'value' => '25.00'], $sent['purchase_units'][0]['amount']);
    same('CART-7', $sent['purchase_units'][0]['custom_id']);
});

test('order counts as paid only when its capture is completed', function (): void {
    foreach (['COMPLETED' => true, 'PENDING' => false, 'DECLINED' => false] as $status => $paid) {
        $transport = new FakeTransport([json(201, [
            'id' => 'ORDER1',
            'status' => 'COMPLETED',
            'purchase_units' => [['payments' => ['captures' => [[
                'id' => 'CAP1',
                'status' => $status,
                'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
            ]]]]],
        ])]);
        $order = (new Orders(client($transport)))->capture('ORDER1', 'capture-1');
        same($paid, $order['paid']);
        same('CAP1', $order['captures'][0]['id']);
        same('{}', $transport->sent[0]['body']);
    }
});

test('refund sends an amount only when it is partial', function (): void {
    $answer = json(201, ['id' => 'R1', 'status' => 'COMPLETED']);
    $transport = new FakeTransport([$answer, $answer]);
    $refunds = new Refunds(client($transport));
    $refunds->create('CAP1', null, 'refund-1');
    $refunds->create('CAP1', Money::of('5', 'USD'), 'refund-2');
    same('{}', $transport->sent[0]['body']);
    same('{"amount":{"currency_code":"USD","value":"5.00"}}', $transport->sent[1]['body']);
});

test('a crafted ID cannot reach another PayPal address', function (): void {
    $transport = new FakeTransport([]);
    throws(InvalidArgumentException::class, fn () => (new Orders(client($transport)))->find('../../v1/x'));
    throws(InvalidArgumentException::class, fn () => (new Refunds(client($transport)))->create('A/B', null, 'key'));
    same(0, count($transport->sent));
});
