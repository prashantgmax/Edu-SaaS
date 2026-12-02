<?php

namespace App\Services\Payments\Gateway;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay through its REST API with Laravel's HTTP client and our own
 * HMAC-SHA256 checks (decision T-04: no SDK).
 *
 *  - Checkout signature = HMAC-SHA256("{order_id}|{payment_id}", key_secret)
 *  - Webhook signature  = HMAC-SHA256(raw body, webhook_secret)
 *
 * Both are compared with hash_equals. Secrets never leave the server and
 * never appear in exceptions or logs.
 */
final class RazorpayGateway implements PaymentGatewayInterface
{
    /**
     * @param  array{key_id?: ?string, key_secret?: ?string, webhook_secret?: ?string, base_url?: string, checkout_script?: string, timeout?: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'razorpay';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['key_id'] ?? null)
            && filled($this->config['key_secret'] ?? null)
            && filled($this->config['webhook_secret'] ?? null);
    }

    public function createOrder(string $reference, int $amountMinor, string $currency, array $notes = []): GatewayOrder
    {
        $body = $this->send(fn (PendingRequest $http) => $http->post('/orders', [
            'amount' => $amountMinor,
            'currency' => $currency,
            'receipt' => mb_substr($reference, 0, 40),
            'notes' => $notes,
        ]));

        if (! is_string($body['id'] ?? null) || (int) ($body['amount'] ?? -1) !== $amountMinor || ($body['currency'] ?? null) !== $currency) {
            throw new GatewayUnavailable('Unexpected order response from Razorpay.');
        }

        return new GatewayOrder($body['id'], $amountMinor, $currency);
    }

    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) ($this->config['key_secret'] ?? '');
        if ($secret === '' || $orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $secret), strtolower($signature));
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower($signature));
    }

    public function fetchPayment(string $paymentId): GatewayPayment
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $paymentId) !== 1) {
            throw new GatewayUnavailable('Invalid payment id.');
        }

        return self::paymentFromEntity($this->send(fn (PendingRequest $http) => $http->get('/payments/'.$paymentId)));
    }

    public function fetchOrderPayments(string $orderId): array
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $orderId) !== 1) {
            throw new GatewayUnavailable('Invalid order id.');
        }

        $body = $this->send(fn (PendingRequest $http) => $http->get('/orders/'.$orderId.'/payments'));

        return array_values(array_map(
            fn (array $entity) => self::paymentFromEntity($entity),
            array_filter((array) ($body['items'] ?? []), 'is_array'),
        ));
    }

    public function checkoutOptions(string $orderId, int $amountMinor, string $currency, array $context): array
    {
        return [
            'key' => (string) $this->config['key_id'],
            'order_id' => $orderId,
            'amount' => $amountMinor,
            'currency' => $currency,
            'name' => (string) ($context['merchant_name'] ?? ''),
            'description' => (string) ($context['description'] ?? ''),
            'prefill' => array_filter([
                'name' => $context['payer_name'] ?? null,
                'email' => $context['payer_email'] ?? null,
                'contact' => $context['payer_mobile'] ?? null,
            ]),
            'notes' => ['reference' => (string) ($context['reference'] ?? '')],
            // One order = one attempt: a failed attempt ends the order, the
            // member starts a new payment (failed payment handling, Phase 7).
            'retry' => ['enabled' => false],
        ];
    }

    public function checkoutScriptUrl(): string
    {
        return (string) ($this->config['checkout_script'] ?? 'https://checkout.razorpay.com/v1/checkout.js');
    }

    public function paymentFromWebhook(array $payload): ?GatewayPayment
    {
        $event = (string) ($payload['event'] ?? '');
        if (! str_starts_with($event, 'payment.') && $event !== 'order.paid') {
            return null;
        }

        $entity = $payload['payload']['payment']['entity'] ?? null;

        return is_array($entity) ? self::paymentFromEntity($entity) : null;
    }

    public function refundedPaymentIdFromWebhook(array $payload): ?string
    {
        if (! str_starts_with((string) ($payload['event'] ?? ''), 'refund.')) {
            return null;
        }

        $paymentId = $payload['payload']['refund']['entity']['payment_id'] ?? null;

        return is_string($paymentId) ? $paymentId : null;
    }

    /**
     * Normalize a Razorpay payment entity (API response or webhook payload).
     *
     * @param  array<string, mixed>  $entity
     */
    public static function paymentFromEntity(array $entity): GatewayPayment
    {
        if (! is_string($entity['id'] ?? null) || ! isset($entity['amount'], $entity['currency'], $entity['status'])) {
            throw new GatewayUnavailable('Unexpected payment data from Razorpay.');
        }

        return new GatewayPayment(
            id: $entity['id'],
            orderId: is_string($entity['order_id'] ?? null) ? $entity['order_id'] : null,
            status: (string) $entity['status'],
            amountMinor: (int) $entity['amount'],
            currency: (string) $entity['currency'],
            method: is_string($entity['method'] ?? null) ? $entity['method'] : null,
            errorCode: is_string($entity['error_code'] ?? null) ? mb_substr($entity['error_code'], 0, 100) : null,
            errorDescription: is_string($entity['error_description'] ?? null) ? mb_substr($entity['error_description'], 0, 500) : null,
        );
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     *
     * @throws GatewayUnavailable
     */
    private function send(callable $call): array
    {
        if (! $this->isConfigured()) {
            throw new GatewayUnavailable('Razorpay is not configured.');
        }

        $http = Http::baseUrl(rtrim((string) ($this->config['base_url'] ?? 'https://api.razorpay.com/v1'), '/'))
            ->withBasicAuth((string) $this->config['key_id'], (string) $this->config['key_secret'])
            ->acceptJson()
            ->asJson()
            ->timeout((int) ($this->config['timeout'] ?? 15));

        try {
            $response = $call($http);
        } catch (ConnectionException) {
            throw new GatewayUnavailable('Razorpay could not be reached.');
        }

        if (! $response->successful()) {
            throw new GatewayUnavailable('Razorpay returned HTTP '.$response->status().'.');
        }

        $body = $response->json();

        return is_array($body) ? $body : throw new GatewayUnavailable('Unexpected response from Razorpay.');
    }
}
