<?php

namespace Tests\Concerns;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Election;
use App\Models\ElectionRule;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalService;
use App\Services\Voters\ApproveVoterListAction;
use App\Services\Voters\FreezeVoterListAction;
use App\Services\Voters\PublishVoterListAction;
use App\Services\Voters\VoterListService;
use Illuminate\Support\Str;

/**
 * Members with a membership history, and voter lists made by the real
 * services. All rule values are test data. Use with BuildsElections and
 * CreatesAdmins.
 */
trait BuildsVoters
{
    /** 21 January 2027, 00:00 in India. */
    protected string $cutoff = '2027-01-20T18:30:00Z';

    /**
     * @param  array<string, mixed>  $values
     */
    protected function decideRules(Election $election, array $values = []): void
    {
        foreach ($values + ['voter_cutoff_at' => $this->cutoff, 'voter_min_membership_months' => 6, 'voter_validity_required' => true, 'voter_fee_check' => 'current_period'] as $key => $value) {
            ElectionRule::query()->where('election_id', $election->id)->where('rule_key', $key)->delete();
            if ($value !== null) {
                (new ElectionRule)->forceFill(['election_id' => $election->id, 'rule_key' => $key, 'value' => $value])->save();
            }
        }
    }

    /**
     * Final candidates published, all voter rules decided, after the cut-off.
     */
    protected function electionWithRules(array $attributes = [], array $rules = []): Election
    {
        $election = $this->inStatus($this->draftElection($attributes), ElectionStatus::FinalCandidatesPublished);
        $this->decideRules($election, $rules);
        $this->travelTo('2027-01-28 06:00:00');

        return $election->fresh();
    }

    protected function statusAt(Member $member, MembershipStatus $status, string $at): void
    {
        (new MembershipStatusHistory)->forceFill(['member_id' => $member->id, 'to_status' => $status, 'changed_at' => $at])->save();
    }

    protected function period(Member $member, string $starts, ?string $expires, string $fee = '0.00', string $type = 'initial', ?PaymentStatus $payment = null): MemberMembership
    {
        $plan = MembershipPlan::query()->first() ?? MembershipPlan::factory()->create();
        $period = (new MemberMembership)->forceFill(array_replace($plan->snapshot(), [
            'member_id' => $member->id, 'period_type' => $type, 'starts_on' => $starts, 'expires_on' => $expires, 'status' => 'active',
            'registration_fee' => $type === 'initial' ? $fee : '0.00', 'renewal_fee' => $type === 'renewal' ? $fee : '0.00',
        ]));
        $period->save();

        if ($payment !== null) {
            $tx = (new PaymentTransaction)->forceFill([
                'reference' => 'PAY-'.Str::upper(Str::random(12)), 'payable_type' => 'member', 'payable_id' => $member->id, 'purpose' => $type === 'renewal' ? 'renewal_fee' : 'registration_fee',
                'user_id' => $member->user_id, 'amount' => $fee, 'currency' => 'INR', 'status' => $payment, 'gateway' => 'razorpay', 'idempotency_key' => (string) Str::uuid(),
            ]);
            $tx->save();
            (new MembershipPayment)->forceFill(['member_id' => $member->id, 'member_membership_id' => $period->id, 'payment_transaction_id' => $tx->id, 'purpose' => $tx->purpose, 'amount' => $fee, 'currency' => 'INR'])->save();
        }

        return $period;
    }

    /**
     * Approved since January 2026, valid until the end of 2027, no fee due.
     */
    protected function voter(string $name = 'Test Voter', array $attributes = [], string $since = '2026-01-10', ?string $expires = '2027-12-31'): Member
    {
        $member = Member::factory()->approved()->create($attributes + ['full_name' => $name]);
        $this->statusAt($member, MembershipStatus::Approved, $since.' 06:00:00');
        $this->period($member, $since, $expires);

        return $member;
    }

    protected function suspend(Member $member, string $at): void
    {
        $member->forceFill(['status' => MembershipStatus::Suspended])->save();
        $this->statusAt($member, MembershipStatus::Suspended, $at);
    }

    protected function assignedOfficer(Election $election, User $admin): User
    {
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($election, $officer, $admin);

        return $officer;
    }

    protected function generate(Election $election, User $by): VoterListVersion
    {
        return app(VoterListService::class)->generate($election, $by)->fresh();
    }

    /**
     * Through the real two-person approval, up to the given status.
     */
    protected function advanceList(VoterListVersion $version, string $to, User $maker, User $checker): VoterListVersion
    {
        $approvals = app(ApprovalService::class);
        foreach ([ApproveVoterListAction::class, PublishVoterListAction::class, FreezeVoterListAction::class] as $action) {
            if ($version->fresh()->status === $to) {
                break;
            }
            if ($version->fresh()->status !== $action::FROM) {
                continue;
            }
            $approvals->approve($approvals->submit($action::KEY, $version->fresh(), [], 'Committee decision', $maker), $checker, 'Checked');
        }

        return $version->fresh();
    }

    /**
     * @return array<string, ?string> name => exclusion reason (null = eligible)
     */
    protected function entries(VoterListVersion $version): array
    {
        return VoterEligibility::query()->where('voter_list_version_id', $version->id)->orderBy('snapshot_member_name')->get()
            ->mapWithKeys(fn (VoterEligibility $e): array => [(string) $e->snapshot_member_name => $e->is_eligible ? null : $e->exclusion_reason])->all();
    }
}
