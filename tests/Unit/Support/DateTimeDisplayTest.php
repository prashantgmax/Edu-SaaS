<?php

namespace Tests\Unit\Support;

use App\Support\DateTimeDisplay;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * C-26: store UTC, display in the organization timezone (Asia/Kolkata).
 */
class DateTimeDisplayTest extends TestCase
{
    public function test_application_timezone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }

    public function test_formats_utc_value_in_display_timezone(): void
    {
        config(['eams.display_timezone' => 'Asia/Kolkata']);

        $utc = CarbonImmutable::parse('2026-01-15 18:45:00', 'UTC');

        $this->assertSame('16-01-2026 12:15 AM', DateTimeDisplay::format($utc));
        $this->assertSame('16-01-2026', DateTimeDisplay::format($utc, 'date'));
    }

    public function test_hindi_times_of_day_are_not_misleading(): void
    {
        app()->setLocale('hi');
        $at = fn (string $indian): string => DateTimeDisplay::format(CarbonImmutable::parse($indian, 'Asia/Kolkata')->utc());

        $this->assertSame(['16-01-2026 12:00 पूर्वाह्न', '16-01-2026 10:00 पूर्वाह्न', '16-01-2026 12:00 अपराह्न', '16-01-2026 10:00 अपराह्न'],
            array_map($at, ['2026-01-16 00:00', '2026-01-16 10:00', '2026-01-16 12:00', '2026-01-16 22:00']));
        $this->assertSame('2026 A', DateTimeDisplay::format(CarbonImmutable::parse('2026-01-16'), 'Y \A'));
    }

    public function test_converts_display_input_to_utc_for_storage(): void
    {
        config(['eams.display_timezone' => 'Asia/Kolkata']);

        $stored = DateTimeDisplay::fromDisplayInput('2026-03-01 09:00');

        $this->assertSame('UTC', $stored->getTimezone()->getName());
        $this->assertSame('2026-03-01 03:30:00', $stored->format('Y-m-d H:i:s'));
    }

    public function test_null_formats_as_empty_string(): void
    {
        $this->assertSame('', DateTimeDisplay::format(null));
    }
}
