<?php

namespace Tests\Unit\Enums;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Enums\NotificationChannel;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * R-4.3-01, R-9.3-01: statuses must match the SRS exactly.
 */
class StatusEnumsTest extends TestCase
{
    public function test_membership_statuses_are_exactly_the_seven_srs_statuses_in_order(): void
    {
        $this->assertSame(
            ['draft', 'submitted', 'pending_verification', 'approved', 'rejected', 'suspended', 'expired'],
            MembershipStatus::values(),
        );
    }

    public function test_nomination_statuses_are_exactly_the_six_srs_statuses_in_order(): void
    {
        $this->assertSame(
            ['submitted', 'payment_pending', 'under_review', 'approved', 'rejected', 'withdrawn'],
            NominationStatus::values(),
        );
    }

    public function test_election_lifecycle_has_no_undefined_cancel_or_postpone_states(): void
    {
        $this->assertNotContains('cancelled', ElectionStatus::values());
        $this->assertNotContains('postponed', ElectionStatus::values());
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function enumsAndLocales(): array
    {
        $cases = [];
        foreach ([MembershipStatus::class, NominationStatus::class, ElectionStatus::class, PaymentStatus::class, TicketStatus::class, NotificationChannel::class] as $enum) {
            foreach (['en', 'hi'] as $locale) {
                $cases[class_basename($enum).' '.$locale] = [$enum, $locale];
            }
        }

        return $cases;
    }

    /**
     * @param  class-string<MembershipStatus|NominationStatus|ElectionStatus|PaymentStatus|TicketStatus|NotificationChannel>  $enum
     */
    #[DataProvider('enumsAndLocales')]
    public function test_every_case_has_a_translated_label(string $enum, string $locale): void
    {
        app()->setLocale($locale);

        foreach ($enum::cases() as $case) {
            $label = $case->label();
            $this->assertNotSame('enums.'.$enum::translationGroup().'.'.$case->value, $label, "Missing {$locale} label for {$enum}::{$case->name}");
            $this->assertNotSame('', trim($label));
        }
    }

    public function test_hindi_labels_are_in_devanagari(): void
    {
        app()->setLocale('hi');

        $this->assertMatchesRegularExpression('/\p{Devanagari}/u', MembershipStatus::Approved->label());
        $this->assertMatchesRegularExpression('/\p{Devanagari}/u', NominationStatus::Withdrawn->label());
    }

    public function test_options_preserve_declaration_order(): void
    {
        $this->assertSame(MembershipStatus::values(), array_keys(MembershipStatus::options()));
    }
}
