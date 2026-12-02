<?php

namespace Tests\Feature\Voters;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Services\Voters\VoterEligibilityCheck as Check;
use App\Support\Elections\VoterRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 16 (SRS §10): active membership, fee status, minimum
 * duration — every reason and every boundary.
 */
class VoterEligibilityRulesTest extends TestCase
{
    use BuildsElections, BuildsVoters, CreatesAdmins, RefreshDatabase;

    private function rules(array $values = []): VoterRules
    {
        return VoterRules::fromArray($values + [
            'voter_cutoff_at' => $this->cutoff, 'voter_min_membership_months' => 6, 'voter_validity_required' => true, 'voter_fee_check' => 'current_period', 'candidates_may_vote' => true,
        ]);
    }

    private function reason(Member $member, array $rules = [], ?MembershipStatus $onCutoff = MembershipStatus::Approved, bool $candidate = false): ?string
    {
        return Check::exclusionReason($member->fresh(['memberships.payments.paymentTransaction']), $this->rules($rules), $onCutoff, $candidate);
    }

    private function approved(): Member
    {
        return Member::factory()->approved()->create();
    }

    public function test_the_cut_off_day_is_the_day_in_india(): void
    {
        $this->assertSame('2027-01-21', $this->rules()->cutoffDate());
        $this->assertSame('2027-01-20', $this->rules(['voter_cutoff_at' => '2027-01-20T18:29:59Z'])->cutoffDate());
        $this->assertSame($this->rules()->toArray(), VoterRules::fromArray($this->rules()->toArray())->toArray());
    }

    public function test_status_now_and_on_the_cut_off(): void
    {
        $member = $this->voter();
        $this->assertNull($this->reason($member));
        foreach ([MembershipStatus::Suspended, MembershipStatus::Expired, MembershipStatus::Submitted, MembershipStatus::Rejected] as $status) {
            $this->assertSame(Check::NOT_MEMBER_ON_CUTOFF, $this->reason($member, [], $status), $status->value);
        }
        $this->assertSame(Check::NOT_MEMBER_ON_CUTOFF, $this->reason($member, [], null));

        foreach (['suspended' => Check::SUSPENDED, 'expired' => Check::EXPIRED, 'rejected' => Check::NOT_APPROVED, 'pending_verification' => Check::NOT_APPROVED, 'submitted' => Check::NOT_APPROVED, 'draft' => Check::NOT_APPROVED] as $status => $reason) {
            $member->forceFill(['status' => $status])->save();
            $this->assertSame($reason, $this->reason($member), $status);
        }
    }

    public function test_minimum_duration_to_the_day(): void
    {
        foreach ([['2026-07-21', 6, null], ['2026-07-22', 6, Check::DURATION_TOO_SHORT], ['2027-01-21', 0, null], ['2027-01-22', 0, Check::NOT_MEMBER_ON_CUTOFF], ['2026-01-21', 12, null], ['2026-01-22', 12, Check::DURATION_TOO_SHORT]] as [$since, $months, $expected]) {
            $this->assertSame($expected, $this->reason($this->voter('V', [], $since), ['voter_min_membership_months' => $months]), "{$since} {$months}");
        }
        // A month without that day ends on its last day.
        $member = $this->voter('V', [], '2026-08-31');
        $this->assertNull($this->reason($member, ['voter_cutoff_at' => '2027-02-28T06:00:00Z']));
        $this->assertSame(Check::DURATION_TOO_SHORT, $this->reason($member, ['voter_cutoff_at' => '2027-02-27T06:00:00Z']));

        // Counted from the first period, not from a renewal.
        $renewed = $this->voter('V', [], '2025-01-10', '2026-12-31');
        $this->period($renewed, '2027-01-01', '2027-12-31', '0.00', 'renewal');
        $this->assertNull($this->reason($renewed, ['voter_min_membership_months' => 24]));
        $this->assertSame(Check::NOT_MEMBER_ON_CUTOFF, $this->reason($this->approved()), 'No membership period at all.');
    }

    public function test_validity_on_the_cut_off_day(): void
    {
        foreach ([['2027-01-20', Check::VALIDITY_ENDED], ['2027-01-21', null], ['2027-01-22', null], [null, null]] as [$expires, $expected]) {
            $member = $this->voter('V', [], '2026-01-10', $expires);
            $this->assertSame($expected, $this->reason($member), (string) $expires);
            $this->assertNull($this->reason($member, ['voter_validity_required' => false]), 'The organization can decide that validity does not matter.');
        }

        // Renewed only after the cut-off: not valid on that day.
        $late = $this->voter('V', [], '2026-01-10', '2027-01-09');
        $this->period($late, '2027-01-25', '2028-01-24', '0.00', 'renewal');
        $this->assertSame(Check::VALIDITY_ENDED, $this->reason($late));
        // Renewed in time.
        $inTime = $this->voter('V', [], '2026-01-10', '2027-01-09');
        $this->period($inTime, '2027-01-10', '2028-01-09', '0.00', 'renewal');
        $this->assertNull($this->reason($inTime));
    }

    public function test_fee_of_the_period_on_the_cut_off(): void
    {
        foreach ([[null, Check::FEE_NOT_PAID], [PaymentStatus::Paid, null], [PaymentStatus::Refunded, Check::FEE_NOT_PAID], [PaymentStatus::PartiallyRefunded, Check::FEE_NOT_PAID],
            [PaymentStatus::Pending, Check::FEE_NOT_PAID], [PaymentStatus::Created, Check::FEE_NOT_PAID], [PaymentStatus::Failed, Check::FEE_NOT_PAID], [PaymentStatus::Expired, Check::FEE_NOT_PAID]] as [$payment, $expected]) {
            $member = $this->approved();
            $this->period($member, '2026-01-10', '2027-12-31', '500.00', 'initial', $payment);
            $this->assertSame($expected, $this->reason($member), (string) $payment?->value);
        }

        // The renewal counts, not the first period ...
        $member = $this->approved();
        $this->period($member, '2025-01-10', '2026-01-09', '500.00', 'initial', PaymentStatus::Paid);
        $this->period($member, '2026-01-10', '2027-12-31', '250.00', 'renewal');
        $this->assertSame(Check::FEE_NOT_PAID, $this->reason($member));
        // ... unless the organization decides for the registration fee.
        $this->assertNull($this->reason($member, ['voter_fee_check' => 'registration_fee']));

        $other = $this->approved();
        $this->period($other, '2025-01-10', '2026-01-09', '500.00', 'initial', PaymentStatus::Refunded);
        $this->period($other, '2026-01-10', '2027-12-31', '250.00', 'renewal', PaymentStatus::Paid);
        $this->assertNull($this->reason($other));
        $this->assertSame(Check::FEE_NOT_PAID, $this->reason($other, ['voter_fee_check' => 'registration_fee']));

        // Without a valid period the last one that had started counts.
        $lapsed = $this->approved();
        $this->period($lapsed, '2026-01-10', '2027-01-09', '500.00');
        $this->assertSame(Check::FEE_NOT_PAID, $this->reason($lapsed, ['voter_validity_required' => false]));
        // A payment for a later period does not help.
        $this->period($lapsed, '2027-02-01', '2028-01-31', '250.00', 'renewal', PaymentStatus::Paid);
        $this->assertSame(Check::FEE_NOT_PAID, $this->reason($lapsed, ['voter_validity_required' => false]));
    }

    public function test_a_payment_of_another_member_never_counts(): void
    {
        $paid = $this->approved();
        $this->period($paid, '2026-01-10', '2027-12-31', '500.00', 'initial', PaymentStatus::Paid);
        $unpaid = $this->approved();
        $this->period($unpaid, '2026-01-10', '2027-12-31', '500.00');
        $this->assertSame([null, Check::FEE_NOT_PAID], [$this->reason($paid), $this->reason($unpaid)]);
    }

    public function test_candidates(): void
    {
        $member = $this->voter();
        $this->assertNull($this->reason($member, [], MembershipStatus::Approved, true));
        $this->assertSame(Check::CANDIDATE, $this->reason($member, ['candidates_may_vote' => false], MembershipStatus::Approved, true));
        $this->assertNull($this->reason($member, ['candidates_may_vote' => false]));
    }

    public function test_every_reason_has_a_text_in_both_languages(): void
    {
        foreach (['en', 'hi'] as $locale) {
            $this->assertSame([], array_diff(Check::REASONS, array_keys(__('voters.reasons', [], $locale))));
            $this->assertSame([], array_diff(array_keys(__('voters.reasons', [], $locale)), Check::REASONS));
        }
    }
}
