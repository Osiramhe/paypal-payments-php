# PayPal Payments for PHP

A small service that takes PayPal payments for a PHP shop. The shop calls it to create an order, capture the payment and send refunds. PayPal calls it when something changes.

It is plain PHP 8.1+ with no third-party packages.

## What it takes care of

- **No double charges.** Every payment request carries an idempotency key. If PayPal times out, the service repeats the request with the same key, so PayPal does the work once.
- **"Paid" means paid.** A PayPal order can be `COMPLETED` while the money is still pending or was declined. The `paid` field is true only when every capture is completed.
- **Webhooks are checked.** PayPal confirms each webhook before it is handled, and each event is handled once however often it is delivered.
- **Amounts are never floats.** They stay decimal strings from start to finish.

## Setup

```bash
cp .env.example .env
```

Fill in `.env`. The client ID and secret come from your app in the [PayPal developer dashboard](https://developer.paypal.com/dashboard/). Then start it:

```bash
php -S localhost:8080 -t public public/index.php   # for development
docker compose up --build                          # or with Docker
```

Under XAMPP, put the project in `htdocs` and call it at `http://localhost/paypal-payments-php/public`. Apache must allow `.htaccess` files: they keep `.env` private. On a real server, point the web root at `public/`. The `var/` folder must be writable.

## API

Every request except `/health` and the webhook needs an `X-Api-Key` header holding `SERVICE_API_KEY`. Call the service from your server, never from the browser, or the key is exposed.

Every `POST` except the webhook also needs an `Idempotency-Key` header of 8 to 64 letters, digits, dashes or underscores. Save the key before you send the request. Use the same key to retry, and a new one for a new attempt, for example after a declined card.

| Request | What it does |
| --- | --- |
| `POST /orders` | Creates an order and returns the `approval_url` |
| `GET /orders/{id}` | Shows an order |
| `POST /orders/{id}/capture` | Takes the payment once the buyer has approved it |
| `POST /captures/{id}/refunds` | Refunds all of a payment, or part of it |
| `POST /webhooks/paypal` | Receives PayPal's webhooks |
| `GET /health` | Shows that the service is running |

### Taking a payment

```bash
curl -X POST http://localhost:8080/orders \
  -H "X-Api-Key: $SERVICE_API_KEY" \
  -H "Idempotency-Key: cart-1001-order-1" \
  -d '{
    "amount": { "value": "25.00", "currency": "USD" },
    "reference": "CART-1001",
    "return_url": "https://shop.example/thanks",
    "cancel_url": "https://shop.example/cart"
  }'
```

Send the buyer to `approval_url`. When they come back, capture the order:

```bash
curl -X POST http://localhost:8080/orders/ORDER_ID/capture \
  -H "X-Api-Key: $SERVICE_API_KEY" \
  -H "Idempotency-Key: cart-1001-capture-1"
```

Before you ship, check that `paid` is true and that the amount and `reference` match your own order.

### Refunding

Send an empty body to refund everything, or an amount to refund part of it:

```json
{ "amount": { "value": "5.00", "currency": "USD" } }
```

### Errors

```json
{ "error": { "code": "paypal_error", "message": "...", "name": "UNPROCESSABLE_ENTITY", "issue": "INSTRUMENT_DECLINED", "debug_id": "..." } }
```

`outcome_unknown` (HTTP 504) means PayPal did not answer. The payment may have gone through, so repeat the request with the **same** key.

## Webhooks

Register `https://your-domain/webhooks/paypal` in the PayPal dashboard and put the webhook's ID in `PAYPAL_WEBHOOK_ID`.

Verified events are written to the PHP error log. To update your shop instead, implement `Osiramhe\PayPal\Webhook\EventHandler` and use it in `public/index.php` in place of `LogHandler`.

PayPal's webhook simulator does not work here, because PayPal cannot verify the simulator's mock events. Test with a sandbox payment.

## Tests

```bash
php tests/run.php
```

The tests use a fake PayPal, so they need no account and no network.

## Limits

- One order has one amount. There are no line items, and no authorise-now-capture-later.
- Handled webhooks are remembered in files under `var/`. If you run several servers, replace `EventLedger` with a database table.
