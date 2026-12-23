<?php

declare(strict_types=1);

use Osiramhe\PayPal\Config;
use Osiramhe\PayPal\Environment;

$settings = [
    'PAYPAL_ENVIRONMENT' => 'live',
    'PAYPAL_CLIENT_ID' => 'id',
    'PAYPAL_CLIENT_SECRET' => 'secret',
    'PAYPAL_WEBHOOK_ID' => 'hook',
    'SERVICE_API_KEY' => str_repeat('a', 32),
];

test('config reads every setting', function () use ($settings): void {
    $config = Config::fromArray($settings);
    same(Environment::Live, $config->environment);
    same('https://api-m.paypal.com', $config->environment->baseUrl());
    same('hook', $config->webhookId);
});

test('config names the setting that is missing', function () use ($settings): void {
    unset($settings['PAYPAL_CLIENT_SECRET']);
    $error = throws(InvalidArgumentException::class, fn () => Config::fromArray($settings));
    same('Missing setting: PAYPAL_CLIENT_SECRET', $error->getMessage());
});

test('config refuses an unknown environment and a short API key', function () use ($settings): void {
    throws(InvalidArgumentException::class, fn () => Config::fromArray(['PAYPAL_ENVIRONMENT' => 'prod'] + $settings));
    throws(InvalidArgumentException::class, fn () => Config::fromArray(['SERVICE_API_KEY' => 'short'] + $settings));
});

test('config reads a .env file with comments, quotes and Windows line endings', function () use ($settings): void {
    $file = temporaryDirectory() . '/env';
    $lines = ['# comment', ''];
    foreach ($settings as $name => $value) {
        $lines[] = "{$name}=\"{$value}\"";
    }
    file_put_contents($file, implode("\r\n", $lines));
    same('secret', Config::load($file)->clientSecret);
});
