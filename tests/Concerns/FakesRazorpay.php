<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Runs the REAL RazorpayGateway against faked HTTP responses (no network,
 * Http::preventStrayRequests). The test keeps a tiny in-memory "gateway"
 * of orders and payments. Signatures are computed with the test secrets,
 * exactly as Razorpay would.
 */
trait FakesRazorpay
{
    protected const RZP_KEY_ID = 'rzp_test_unitkey';

    protected const RZP_KEY_SECRET = 'unit-test-key-secret';

    protected const RZP_WEBHOOK_SECRET = 'unit-test-webhook-secret';

    /** @var array<string, array<string, mixed>> gateway payment entities by id */
    protected array $gatewayPayments = [];

    /** @var array<string, array<string, mixed>> orders created through the API */
    protected array $gatewayOrders = [];

    protected bool $gatewayDown = false;

    protected function fakeRazorpay(): void
    {
        config([
            'payments.gateway' => 'razorpay',
            'payments.razorpay.key_id' => self::RZP_KEY_ID,
            'payments.razorpay.key_secret' => self::RZP_KEY_SECRET,
            'payments.razorpay.webhook_secret' => self::RZP_WEBHOOK_SECRET,
            'payments.razorpay.base_url' => 'https://api.razorpay.com/v1',
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($this->gatewayDown) {
                return Http::response(['error' => ['description' => 'Service unavailable']], 503);
            }

            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'POST' && $path === '/v1/orders') {
                $id = 'order_TEST'.str_pad((string) (count($this->gatewayOrders) + 1), 6, '0', STR_PAD_LEFT);
                $this->gatewayOrders[$id] = ['id' => $id, 'amount' => $request['amount'], 'currency' => $request['currency'], 'receipt' => $request['receipt'], 'status' => 'created'];

                return Http::response($this->gatewayOrders[$id]);
            }

            if ($request->method() === 'GET' && preg_match('#^/v1/payments/([A-Za-z0-9_]+)$#', $path, $m)) {
                return isset($this->gatewayPayments[$m[1]])
                    ? Http::response($this->gatewayPayments[$m[1]])
                    : Http::response(['error' => ['description' => 'Not found']], 404);
            }

            if ($request->method() === 'GET' && preg_match('#^/v1/orders/([A-Za-z0-9_]+)/payments$#', $path, $m)) {
                $items = array_values(array_filter($this->gatewayPayments, fn ($p) => $p['order_id'] === $m[1]));

                return Http::response(['entity' => 'collection', 'count' => count($items), 'items' => $items]);
            }

            return Http::response(['error' => ['description' => 'Unknown endpoint']], 404);
        });
    }

    /**
     * Register a payment at the fake gateway and return its entity.
     *
     * @return array<string, mixed>
     */
    protected function gatewayPayment(string $orderId, string $status, int $amountMinor, string $currency = 'INR', ?string $id = null): array
    {
        $id ??= 'pay_TEST'.str_pad((string) (count($this->gatewayPayments) + 1), 6, '0', STR_PAD_LEFT);

        return $this->gatewayPayments[$id] = [
            'id' => $id,
            'entity' => 'payment',
            'amount' => $amountMinor,
            'currency' => $currency,
            'status' => $status,
            'order_id' => $orderId,
            'method' => 'upi',
            'captured' => $status === 'captured',
            'error_code' => $status === 'failed' ? 'BAD_REQUEST_ERROR' : null,
            'error_description' => $status === 'failed' ? 'Payment was cancelled by the user' : null,
        ];
    }

    protected function checkoutSignature(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId.'|'.$paymentId, self::RZP_KEY_SECRET);
    }

    /**
     * POST a webhook exactly as Razorpay does: raw JSON body + HMAC header.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postWebhook(array $payload, ?string $eventId = null, ?string $signature = null): TestResponse
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);

        return $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $raw, self::RZP_WEBHOOK_SECRET),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId ?? 'evt_'.bin2hex(random_bytes(8)),
        ], $raw);
    }

    /**
     * @param  array<string, mixed>  $paymentEntity
     * @return array<string, mixed>
     */
    protected function paymentEvent(string $event, array $paymentEntity): array
    {
        return [
            'entity' => 'event',
            'account_id' => 'acc_TEST',
            'event' => $event,
            'contains' => ['payment'],
            'payload' => ['payment' => ['entity' => $paymentEntity]],
            'created_at' => now()->timestamp,
        ];
    }
}
