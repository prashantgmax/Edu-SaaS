<?php

namespace Tests\Unit\Notifications;

use App\Notifications\WhatsApp\WhatsAppMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WhatsAppMessageTest extends TestCase
{
    public function test_accepts_e164_recipient_and_template(): void
    {
        $message = new WhatsAppMessage('+919876543210', 'membership_decision', 'hi', ['A']);

        $this->assertSame('+919876543210', $message->to);
        $this->assertSame('hi', $message->language);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRecipients(): array
    {
        return [
            'no plus' => ['919876543210'],
            'spaces' => ['+91 98765 43210'],
            'too short' => ['+9112'],
            'letters' => ['+91abc4567890'],
        ];
    }

    #[DataProvider('invalidRecipients')]
    public function test_rejects_non_e164_recipient(string $recipient): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WhatsAppMessage($recipient, 'otp', 'en');
    }

    public function test_rejects_invalid_template_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WhatsAppMessage('+919876543210', 'Bad Template!', 'en');
    }

    public function test_pending_message_gets_recipient_later(): void
    {
        $pending = WhatsAppMessage::template('election_announcement', 'en', ['X']);

        $this->assertSame('+919876543210', $pending->to('+919876543210')->to);
    }
}
