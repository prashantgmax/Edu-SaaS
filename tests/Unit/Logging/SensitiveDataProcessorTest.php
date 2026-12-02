<?php

namespace Tests\Unit\Logging;

use App\Logging\RedactSensitiveData;
use App\Logging\SensitiveDataProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

/**
 * Logs must never contain OTPs, passwords, tokens or ballot selections.
 */
class SensitiveDataProcessorTest extends TestCase
{
    private function process(array $context, array $extra = []): LogRecord
    {
        $processor = new SensitiveDataProcessor((array) config('logging.redact_keys'));

        return $processor(new LogRecord(new DateTimeImmutable, 'test', Level::Info, 'message', $context, $extra));
    }

    public function test_redacts_credentials_otps_and_tokens(): void
    {
        $record = $this->process([
            'password' => 'Secret#123',
            'otp' => '482913',
            'access_token' => 'abc.def',
            'Authorization' => 'Bearer xyz',
            'user_id' => 42,
        ]);

        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['password']);
        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['otp']);
        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['access_token']);
        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['Authorization']);
        $this->assertSame(42, $record->context['user_id']);
    }

    public function test_redacts_ballot_selections_at_any_depth(): void
    {
        $record = $this->process([
            'request' => [
                'election_id' => 7,
                'ballot' => ['position_1' => 'option-uuid'],
                'contests' => [['ballot_option_id' => 'x'], ['selection' => 'y']],
            ],
        ]);

        $request = $record->context['request'];
        $this->assertSame(7, $request['election_id']);
        $this->assertSame(SensitiveDataProcessor::MASK, $request['ballot']);
        $this->assertSame(SensitiveDataProcessor::MASK, $request['contests'][0]['ballot_option_id']);
        $this->assertSame(SensitiveDataProcessor::MASK, $request['contests'][1]['selection']);
    }

    public function test_matching_is_case_and_dash_insensitive_and_covers_extra(): void
    {
        $record = $this->process(['X-CSRF-TOKEN' => 'a', 'OTP_Code' => '1'], ['refresh-token' => 'r']);

        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['X-CSRF-TOKEN']);
        $this->assertSame(SensitiveDataProcessor::MASK, $record->context['OTP_Code']);
        $this->assertSame(SensitiveDataProcessor::MASK, $record->extra['refresh-token']);
    }

    public function test_every_file_channel_is_tapped_with_redaction(): void
    {
        foreach (['app', 'payment', 'security', 'election', 'single', 'daily'] as $channel) {
            $this->assertContains(
                RedactSensitiveData::class,
                (array) config("logging.channels.{$channel}.tap"),
                "Channel [{$channel}] is not redacted.",
            );
        }
    }
}
