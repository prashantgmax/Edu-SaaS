<?php

namespace App\Services\Payments\Gateway;

/**
 * A payment attempt as reported by the gateway (API response or a
 * signature-verified webhook), normalized.
 */
final class GatewayPayment
{
    public const CAPTURED = 'captured';

    public const AUTHORIZED = 'authorized';

    public const FAILED = 'failed';

    public const REFUNDED = 'refunded';

    public const CREATED = 'created';

    public function __construct(
        public readonly string $id,
        public readonly ?string $orderId,
        public readonly string $status,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly ?string $method = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorDescription = null,
    ) {}

    public function isCaptured(): bool
    {
        return $this->status === self::CAPTURED;
    }
}
