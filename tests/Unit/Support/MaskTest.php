<?php

namespace Tests\Unit\Support;

use App\Support\Mask;
use PHPUnit\Framework\TestCase;

class MaskTest extends TestCase
{
    public function test_masks_international_phone_keeping_country_code_and_last_four(): void
    {
        $this->assertSame('+91******3210', Mask::phone('+919876543210'));
    }

    public function test_masks_national_phone(): void
    {
        $this->assertSame('******3210', Mask::phone('9876543210'));
    }

    public function test_short_or_empty_phone(): void
    {
        $this->assertSame('', Mask::phone(null));
        $this->assertSame('***', Mask::phone('123'));
    }

    public function test_masks_email_local_part(): void
    {
        $this->assertSame('so*******@example.com', Mask::email('someone99@example.com'));
        $this->assertSame('a***@example.com', Mask::email('a@example.com'));
        $this->assertSame('', Mask::email('not-an-email'));
    }
}
