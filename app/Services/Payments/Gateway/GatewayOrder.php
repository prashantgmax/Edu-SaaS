<?php

namespace App\Services\Payments\Gateway;

/**
 * An order created at the gateway for one payment transaction.
 */
final class GatewayOrder
{
    public function __construct(
        public readonly string $id,
        public readonly int $amountMinor,
        public readonly string $currency,
    ) {}
}
