<?php

namespace Tests\Unit\Support;

use App\Exceptions\InsecureConfigurationException;
use App\Support\ProductionGuard;
use Illuminate\Config\Repository;
use PHPUnit\Framework\TestCase;

class ProductionGuardTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function guard(array $overrides = []): ProductionGuard
    {
        $config = new Repository;
        $safe = [
            'app.debug' => false,
            'app.url' => 'https://members.example.org',
            'mail.default' => 'smtp',
            'whatsapp.driver' => 'cloud_api',
            'whatsapp.non_production_drivers' => ['log', 'fake'],
            'session.secure' => true,
            'session.http_only' => true,
            'otp.channels' => ['whatsapp', 'email'],
            'otp.non_production_channels' => ['fake'],
        ];

        foreach (array_merge($safe, $overrides) as $key => $value) {
            $config->set($key, $value);
        }

        return new ProductionGuard($config);
    }

    public function test_safe_configuration_has_no_violations(): void
    {
        $this->assertSame([], $this->guard()->violations());
        $this->assertSame([], $this->guard(['payments.razorpay.key_id' => 'rzp_live_abc123'])->violations());
        $this->guard()->enforce();
        $this->addToAssertionCount(1);
    }

    public function test_each_unsafe_setting_is_reported(): void
    {
        $cases = [
            ['app.debug' => true],
            ['app.url' => 'http://members.example.org'],
            ['mail.default' => 'log'],
            ['mail.default' => 'array'],
            ['whatsapp.driver' => 'log'],
            ['whatsapp.driver' => 'fake'],
            ['session.secure' => false],
            ['session.http_only' => false],
            ['otp.channels' => ['fake']],
            ['otp.channels' => ['email', 'fake']],
            ['payments.razorpay.key_id' => 'rzp_test_abc123'], // test mode = fake money
        ];

        foreach ($cases as $override) {
            $this->assertCount(1, $this->guard($override)->violations(), 'Not reported: '.json_encode($override));
        }
    }

    public function test_enforce_throws_with_all_violations(): void
    {
        try {
            $this->guard(['app.debug' => true, 'whatsapp.driver' => 'log'])->enforce();
            $this->fail('Expected InsecureConfigurationException.');
        } catch (InsecureConfigurationException $e) {
            $this->assertCount(2, $e->violations);
        }
    }
}
