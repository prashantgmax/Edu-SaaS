<?php

namespace App\Services\Otp;

use App\Services\Otp\Channels\EmailOtpChannel;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Otp\Channels\OtpChannel;
use App\Services\Otp\Channels\WhatsAppOtpChannel;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves the ordered OTP channels from config('otp.channels').
 * There is deliberately no SMS or voice channel (SRS closing note).
 */
final class OtpChannelManager
{
    private const CHANNELS = [
        'whatsapp' => WhatsAppOtpChannel::class,
        'email' => EmailOtpChannel::class,
        'fake' => FakeOtpChannel::class,
    ];

    public function __construct(private readonly Container $container) {}

    /**
     * @return list<OtpChannel>
     */
    public function channels(): array
    {
        $names = (array) config('otp.channels', []);

        if ($names === []) {
            throw new InvalidArgumentException('No OTP channel configured (OTP_CHANNELS).');
        }

        return array_map(function (string $name): OtpChannel {
            if (! isset(self::CHANNELS[$name])) {
                throw new InvalidArgumentException("Unsupported OTP channel [{$name}].");
            }

            return $this->container->make(self::CHANNELS[$name]);
        }, array_values($names));
    }
}
