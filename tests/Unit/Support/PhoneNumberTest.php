<?php

namespace Tests\Unit\Support;

use App\Support\LoginIdentifier;
use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function inputs(): array
    {
        return [
            'bare 10 digits' => ['9876543210', '+919876543210'],
            'spaces and dash' => ['+91 98765-43210', '+919876543210'],
            'trunk zero' => ['09876543210', '+919876543210'],
            'country code no plus' => ['919876543210', '+919876543210'],
            'double zero prefix' => ['0091 9876543210', '+919876543210'],
            'other country' => ['+14155552671', '+14155552671'],
            'too short' => ['12345', null],
            'indian landline-like' => ['+911234567890', null],
            'letters' => ['98765abc10', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_normalizes_to_e164(string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public function test_login_identifier_detects_email_and_mobile(): void
    {
        $email = LoginIdentifier::parse('  Teacher@Example.ORG ');
        $this->assertSame('email', $email->type);
        $this->assertSame('teacher@example.org', $email->value);

        $mobile = LoginIdentifier::parse('98765 43210');
        $this->assertSame('mobile', $mobile->type);
        $this->assertSame('+919876543210', $mobile->value);

        $this->assertFalse(LoginIdentifier::parse('not valid')->isValid());
        $this->assertSame($mobile->hash(), LoginIdentifier::parse('+919876543210')->hash());
        $this->assertSame(64, strlen($mobile->hash()));
    }
}
