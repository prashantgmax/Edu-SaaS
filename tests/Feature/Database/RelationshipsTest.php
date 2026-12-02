<?php

namespace Tests\Feature\Database;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\BallotOption;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\FileUpload;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\MemberDocument;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Models\VoterParticipation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 2 "relationships tested": the main object graph resolves in both
 * directions.
 */
class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['eams.super_admin.email' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_member_profile_graph(): void
    {
        $plan = MembershipPlan::factory()->create();
        $gender = MasterOption::query()->where('type', MasterOption::TYPE_GENDER)->where('code', 'male')->firstOrFail();
        $member = Member::factory()->create(['membership_plan_id' => $plan->id, 'gender_option_id' => $gender->id]);

        $address = new MemberAddress(['address' => 'मकान 12, शिक्षक कॉलोनी', 'pin_code' => '110001']);
        $address->forceFill(['member_id' => $member->id, 'type' => MemberAddress::TYPE_PRIMARY])->save();

        $photo = FileUpload::factory()->create(['purpose' => MemberDocument::TYPE_PROFILE_PHOTO]);
        (new MemberDocument)->forceFill([
            'member_id' => $member->id, 'document_type' => MemberDocument::TYPE_PROFILE_PHOTO, 'file_upload_id' => $photo->id,
        ])->save();

        $period = (new MemberMembership)->forceFill([
            'member_id' => $member->id, 'membership_plan_id' => $plan->id, 'period_type' => 'initial',
            'starts_on' => now()->toDateString(), 'expires_on' => now()->addYear()->toDateString(), 'status' => 'active',
            'plan_code' => $plan->code, 'plan_name_en' => $plan->name_en, 'plan_name_hi' => $plan->name_hi,
            'registration_fee' => $plan->registration_fee, 'renewal_fee' => $plan->renewal_fee, 'currency' => 'INR',
            'validity_months' => 12,
        ]);
        $period->save();

        $member->load(['user', 'membershipPlan', 'gender', 'address', 'documents.fileUpload', 'memberships']);

        $this->assertTrue($member->user->is(User::query()->findOrFail($member->user_id)));
        $this->assertSame($member->id, $member->user->member()->firstOrFail()->id);
        $this->assertTrue($member->membershipPlan->is($plan));
        $this->assertSame('male', $member->gender->code);
        $this->assertSame('110001', $member->address->pin_code);
        $this->assertSame(MembershipStatus::Draft, $member->status);
        $this->assertTrue($member->documents->first()->fileUpload->is($photo));
        $this->assertSame('100.00', $member->memberships->first()->registration_fee);
    }

    public function test_payment_graph_uses_morph_keys(): void
    {
        $member = Member::factory()->create();

        $transaction = (new PaymentTransaction)->forceFill([
            'reference' => Str::random(24), 'payable_type' => 'member', 'payable_id' => $member->id,
            'purpose' => PaymentTransaction::PURPOSE_REGISTRATION_FEE, 'user_id' => $member->user_id,
            'amount' => '100.00', 'currency' => 'INR', 'status' => PaymentStatus::Created, 'gateway' => 'razorpay',
        ]);
        $transaction->save();

        (new MembershipPayment)->forceFill([
            'member_id' => $member->id, 'payment_transaction_id' => $transaction->id,
            'purpose' => 'registration_fee', 'amount' => '100.00', 'currency' => 'INR',
        ])->save();

        $transaction = $transaction->fresh(['payable', 'user', 'membershipPayment.member']);

        $this->assertTrue($transaction->payable->is($member));
        $this->assertTrue($transaction->membershipPayment->member->is($member));
        $this->assertSame(PaymentStatus::Created, $transaction->status);
        $this->assertSame('member', $transaction->getRawOriginal('payable_type'));
    }

    public function test_election_nomination_candidate_and_ballot_option_graph(): void
    {
        $candidate = Candidate::factory()->create();
        $optionId = BallotOption::query()->insertGetId([
            'election_id' => $candidate->election_id, 'election_position_id' => $candidate->election_position_id,
            'candidate_id' => $candidate->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $election = Election::query()->with([
            'electionLevel', 'positions.position', 'positions.candidates.member',
            'positions.ballotOptions.candidate', 'nominations.member', 'candidates',
        ])->findOrFail($candidate->election_id);

        $this->assertSame('national', $election->electionLevel->code);
        $post = $election->positions->sole();
        $this->assertTrue($post->candidates->sole()->is($candidate));
        $this->assertSame($optionId, $post->ballotOptions->sole()->id);
        $this->assertTrue($post->ballotOptions->sole()->candidate->is($candidate));
        $this->assertTrue($election->nominations->sole()->is($candidate->nomination));
        $this->assertTrue($candidate->nomination->candidate()->firstOrFail()->is($candidate));
        $this->assertTrue($candidate->member->nominations()->firstOrFail()->is($candidate->nomination));
    }

    public function test_voter_list_graph_and_frozen_list_relation(): void
    {
        $post = ElectionPosition::factory()->create();
        $member = Member::factory()->approved()->create();

        $version = (new VoterListVersion)->forceFill([
            'election_id' => $post->election_id, 'version_number' => 1, 'status' => VoterListVersion::STATUS_FROZEN,
        ]);
        $version->save();

        $entry = (new VoterEligibility)->forceFill([
            'voter_list_version_id' => $version->id, 'member_id' => $member->id, 'is_eligible' => true,
        ]);
        $entry->save();

        (new VoterParticipation)->forceFill([
            'election_id' => $post->election_id, 'election_position_id' => $post->id,
            'member_id' => $member->id, 'voter_eligibility_id' => $entry->id,
        ])->save();

        $election = Election::query()->with(['frozenVoterList.entries.member', 'positions.participations'])->findOrFail($post->election_id);

        $this->assertTrue($election->frozenVoterList->is($version));
        $this->assertTrue($election->frozenVoterList->entries->sole()->member->is($member));
        $this->assertFalse($election->positions->sole()->participations->sole()->has_voted);
    }

    public function test_admin_role_relationship(): void
    {
        $officer = User::factory()->withRole(Role::ELECTION_OFFICER)->create();

        $this->assertSame(Role::ELECTION_OFFICER, $officer->role->slug);
        $this->assertTrue($officer->role->is_admin_role);
        $this->assertSame('चुनाव अधिकारी', (function () use ($officer) {
            app()->setLocale('hi');

            return $officer->role->label();
        })());
    }

    public function test_bilingual_attribute_helper_falls_back_to_english(): void
    {
        $plan = MembershipPlan::factory()->create(['name_en' => 'Standard', 'name_hi' => 'मानक']);

        $this->assertSame('मानक', $plan->localized('name', 'hi'));
        $this->assertSame('Standard', $plan->localized('name', 'en'));

        $plan->name_hi = '';
        $this->assertSame('Standard', $plan->localized('name', 'hi'));
    }
}
