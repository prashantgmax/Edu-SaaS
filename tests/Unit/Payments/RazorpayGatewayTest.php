<?php

namespace Tests\Unit\Payments;

use App\Services\Payments\Gateway\GatewayUnavailable;
use App\Services\Payments\Gateway\RazorpayGateway;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Signature checks and parsing of the Razorpay gateway (no network).
 */
class RazorpayGatewayTest extends TestCase
{
    private function gateway(array $overrides = []): RazorpayGateway
    {
        return new RazorpayGateway(array_merge([
            'key_id' => 'rzp_test_key', 'key_secret' => 'secret_abc', 'webhook_secret' => 'whsec_xyz',
            'base_url' => 'https://api.razorpay.com/v1', 'timeout' => 5,
        ], $overrides));
    }

    public function test_checkout_signature(): void
    {
        $good = hash_hmac('sha256', 'order_1|pay_1', 'secret_abc');

        $this->assertTrue($this->gateway()->verifyCheckoutSignature('order_1', 'pay_1', $good));
        $this->assertTrue($this->gateway()->verifyCheckoutSignature('order_1', 'pay_1', strtoupper($good)));
        $this->assertFalse($this->gateway()->verifyCheckoutSignature('order_1', 'pay_2', $good));
        $this->assertFalse($this->gateway()->verifyCheckoutSignature('order_1', 'pay_1', ''));
        $this->assertFalse($this->gateway(['key_secret' => ''])->verifyCheckoutSignature('order_1', 'pay_1', hash_hmac('sha256', 'order_1|pay_1', '')));
    }

    public function test_webhook_signature_covers_the_exact_raw_body(): void
    {
        $body = '{"event":"payment.captured"}';
        $good = hash_hmac('sha256', $body, 'whsec_xyz');

        $this->assertTrue($this->gateway()->verifyWebhookSignature($body, $good));
        $this->assertFalse($this->gateway()->verifyWebhookSignature($body.' ', $good));
        $this->assertFalse($this->gateway()->verifyWebhookSignature($body, hash_hmac('sha256', $body, 'secret_abc')));
    }

    public function test_not_configured_without_all_three_secrets(): void
    {
        $this->assertTrue($this->gateway()->isConfigured());
        foreach (['key_id', 'key_secret', 'webhook_secret'] as $key) {
            $this->assertFalse($this->gateway([$key => null])->isConfigured(), $key);
        }

        $this->expectException(GatewayUnavailable::class);
        $this->gateway(['key_secret' => null])->createOrder('PAY-1', 100, 'INR');
    }

    public function test_order_response_must_match_the_request(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_X', 'amount' => 1, 'currency' => 'INR'])]);

        $this->expectException(GatewayUnavailable::class);
        $this->gateway()->createOrder('PAY-1', 50000, 'INR');
    }

    public function test_errors_never_leak_credentials(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => 'bad'], 401)]);

        try {
            $this->gateway()->fetchPayment('pay_1');
            $this->fail('Expected an exception.');
        } catch (GatewayUnavailable $e) {
            $this->assertStringNotContainsString('secret_abc', $e->getMessage());
            $this->assertStringNotContainsString('rzp_test_key', $e->getMessage());
        }

        $this->expectException(GatewayUnavailable::class);
        $this->gateway()->fetchPayment('../orders');
    }

    public function test_checkout_options_contain_no_secret(): void
    {
        $options = $this->gateway()->checkoutOptions('order_1', 50000, 'INR', ['reference' => 'PAY-1']);
        $json = json_encode($options);

        $this->assertSame('rzp_test_key', $options['key']);
        $this->assertSame(['enabled' => false], $options['retry']);
        $this->assertStringNotContainsString('secret_abc', $json);
        $this->assertStringNotContainsString('whsec_xyz', $json);
    }

    public function test_minor_units(): void
    {
        $this->assertSame(50050, Money::toMinorUnits('500.50'));
        $this->assertSame(1, Money::toMinorUnits('0.01'));
        $this->assertSame('500.50', Money::fromMinorUnits(50050));
        $this->assertSame('0.00', Money::fromMinorUnits(0));
    }
}
