<?php

declare(strict_types=1);

use Osiramhe\PayPal\Api\Application;
use Osiramhe\PayPal\Api\Reply;
use Osiramhe\PayPal\Api\Request;
use Osiramhe\PayPal\Auth\FileTokenCache;
use Osiramhe\PayPal\Auth\TokenProvider;
use Osiramhe\PayPal\Config;
use Osiramhe\PayPal\Http\CurlTransport;
use Osiramhe\PayPal\Orders;
use Osiramhe\PayPal\PayPalClient;
use Osiramhe\PayPal\Refunds;
use Osiramhe\PayPal\Webhook\EventLedger;
use Osiramhe\PayPal\Webhook\LogHandler;
use Osiramhe\PayPal\Webhook\SignatureVerifier;

ini_set('display_errors', '0');

$root = dirname(__DIR__);
require $root . '/autoload.php';

try {
    $config = Config::load($root . '/.env');
} catch (InvalidArgumentException $exception) {
    error_log($exception->getMessage());
    Reply::error(500, 'not_configured', 'The service is not configured. See the error log.')->emit();
    exit;
}

$storage = $root . '/var';
$transport = new CurlTransport();
$client = new PayPalClient(
    $config->environment,
    $transport,
    new TokenProvider($config, $transport, new FileTokenCache($storage)),
);

$application = new Application(
    $config->serviceApiKey,
    new Orders($client),
    new Refunds($client),
    new SignatureVerifier($client, $config->webhookId),
    new EventLedger($storage),
    new LogHandler(), // Swap in your own EventHandler to update your shop.
);

$application->handle(Request::fromGlobals())->emit();
