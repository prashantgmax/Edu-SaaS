<?php

namespace App\Support;

use App\Exceptions\InsecureConfigurationException;
use Illuminate\Contracts\Config\Repository;

/**
 * Fail-closed check of production configuration.
 *
 * In production the application refuses to boot when a setting would leak
 * data or silently drop messages: debug mode, log/array mailers, log/fake
 * WhatsApp drivers, non-HTTPS URL, insecure session cookies.
 */
final class ProductionGuard
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @return list<string> human-readable violations (empty = OK)
     */
    public function violations(): array
    {
        $violations = [];

        if ((bool) $this->config->get('app.debug')) {
            $violations[] = 'APP_DEBUG must be false in production.';
        }

        if (! str_starts_with((string) $this->config->get('app.url'), 'https://')) {
            $violations[] = 'APP_URL must use https:// in production.';
        }

        if (in_array($this->config->get('mail.default'), ['log', 'array'], true)) {
            $violations[] = 'MAIL_MAILER must be a real mail transport in production (not log/array).';
        }

        $nonProductionDrivers = (array) $this->config->get('whatsapp.non_production_drivers', []);
        if (in_array($this->config->get('whatsapp.driver'), $nonProductionDrivers, true)) {
            $violations[] = 'WHATSAPP_DRIVER must be a real Official Business API driver in production.';
        }

        $fakeOtpChannels = array_intersect(
            (array) $this->config->get('otp.channels', []),
            (array) $this->config->get('otp.non_production_channels', ['fake']),
        );
        if ($fakeOtpChannels !== []) {
            $violations[] = 'OTP_CHANNELS must not include a fake channel in production.';
        }

        // Razorpay test-mode keys accept test cards: that would be a fake
        // payment success in production (roadmap Phase 7 CRITICAL).
        $razorpayKey = (string) $this->config->get('payments.razorpay.key_id', '');
        if ($razorpayKey !== '' && ! str_starts_with($razorpayKey, 'rzp_live_')) {
            $violations[] = 'RAZORPAY_KEY_ID must be a live key (rzp_live_...) in production.';
        }

        if (! (bool) $this->config->get('session.secure')) {
            $violations[] = 'SESSION_SECURE_COOKIE must be true in production.';
        }

        if (! (bool) $this->config->get('session.http_only', true)) {
            $violations[] = 'SESSION_HTTP_ONLY must be true in production.';
        }

        return $violations;
    }

    /**
     * @throws InsecureConfigurationException
     */
    public function enforce(): void
    {
        $violations = $this->violations();

        if ($violations !== []) {
            throw new InsecureConfigurationException($violations);
        }
    }
}
