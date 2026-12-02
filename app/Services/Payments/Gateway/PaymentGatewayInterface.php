<?php

namespace App\Services\Payments\Gateway;

/**
 * Payment provider abstraction (roadmap Phase 7, decision T-04).
 * Implementations: RazorpayGateway (other approved providers later).
 *
 * Amounts are integers in the smallest currency unit (paise).
 */
interface PaymentGatewayInterface
{
    public function name(): string;

    /**
     * True when credentials are present; otherwise online payment is off.
     */
    public function isConfigured(): bool;

    /**
     * @param  array<string, string>  $notes
     *
     * @throws GatewayUnavailable
     */
    public function createOrder(string $reference, int $amountMinor, string $currency, array $notes = []): GatewayOrder;

    /**
     * Checkout callback signature (constant-time comparison).
     */
    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool;

    /**
     * Webhook signature over the raw request body (constant-time comparison).
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool;

    /**
     * @throws GatewayUnavailable
     */
    public function fetchPayment(string $paymentId): GatewayPayment;

    /**
     * @return list<GatewayPayment>
     *
     * @throws GatewayUnavailable
     */
    public function fetchOrderPayments(string $orderId): array;

    /**
     * Options for the browser checkout widget (public key, order id, ...).
     * Never includes a secret.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function checkoutOptions(string $orderId, int $amountMinor, string $currency, array $context): array;

    public function checkoutScriptUrl(): string;

    /**
     * The payment carried by a (signature-verified) webhook payload, if any.
     *
     * @param  array<string, mixed>  $payload
     */
    public function paymentFromWebhook(array $payload): ?GatewayPayment;

    /**
     * For refund events: the gateway payment id that was refunded.
     *
     * @param  array<string, mixed>  $payload
     */
    public function refundedPaymentIdFromWebhook(array $payload): ?string;
}
