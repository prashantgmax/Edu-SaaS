<?php

namespace Tests\Feature\Database;

use App\Enums\NominationStatus;
use App\Models\BallotOption;
use App\Models\BallotRecord;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Support\Ballot\BallotId;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Rules that MySQL itself enforces, independent of application code.
 */
class IntegrityConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function assertRejectedByDatabase(callable $write, string $message): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail($message);
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_duplicate_nomination_for_same_post_is_rejected(): void
    {
        $nomination = Nomination::factory()->create();

        $this->assertRejectedByDatabase(fn () => Nomination::factory()->create([
            'election_position_id' => $nomination->election_position_id,
            'election_id' => $nomination->election_id,
            'member_id' => $nomination->member_id,
        ]), 'A second nomination for the same member and post must be rejected.');
    }

    public function test_nomination_post_must_belong_to_the_election(): void
    {
        $post = ElectionPosition::factory()->create();
        $otherElection = Election::factory()->create();

        $this->assertRejectedByDatabase(fn () => Nomination::factory()->create([
            'election_position_id' => $post->id,
            'election_id' => $otherElection->id,
        ]), 'A post from another election must be rejected.');
    }

    public function test_only_one_frozen_voter_list_per_election(): void
    {
        $election = Election::factory()->create();
        $make = fn (int $version, string $status) => DB::table('voter_list_versions')->insert([
            'election_id' => $election->id, 'version_number' => $version, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $make(1, VoterListVersion::STATUS_FROZEN);
        $make(2, VoterListVersion::STATUS_SUPERSEDED);

        $this->assertRejectedByDatabase(fn () => $make(3, VoterListVersion::STATUS_FROZEN), 'A second frozen list must be rejected.');
        $this->assertSame(2, VoterListVersion::query()->where('election_id', $election->id)->count());
    }

    public function test_only_one_open_payment_order_per_payable_and_purpose(): void
    {
        $member = Member::factory()->create();
        $insert = fn (string $status) => DB::table('payment_transactions')->insert([
            'reference' => Str::random(20), 'payable_type' => 'member', 'payable_id' => $member->id,
            'purpose' => 'registration_fee', 'user_id' => $member->user_id, 'amount' => '100.00',
            'currency' => 'INR', 'status' => $status, 'gateway' => 'razorpay',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $insert('failed');
        $insert('created');
        $insert('expired');

        $this->assertRejectedByDatabase(fn () => $insert('pending'), 'A second open order must be rejected.');
        $this->assertRejectedByDatabase(fn () => $insert('created'), 'A second open order must be rejected.');
    }

    public function test_maker_cannot_be_checker(): void
    {
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $row = [
            'action_key' => 'voters.freeze', 'subject_type' => 'voter_list_version', 'subject_id' => 1,
            'payload' => '{}', 'subject_fingerprint' => str_repeat('a', 64), 'reason' => 'test',
            'status' => 'pending', 'requested_by_user_id' => $maker->id,
            'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('approval_requests')->insert($row + ['decided_by_user_id' => $checker->id]);

        $this->assertRejectedByDatabase(
            fn () => DB::table('approval_requests')->insert($row + ['decided_by_user_id' => $maker->id]),
            'Maker approving their own request must be rejected.',
        );
    }

    public function test_one_participation_per_voter_per_contest(): void
    {
        $post = ElectionPosition::factory()->create();
        $member = Member::factory()->approved()->create();
        $versionId = DB::table('voter_list_versions')->insertGetId([
            'election_id' => $post->election_id, 'version_number' => 1, 'status' => 'frozen',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $eligibilityId = DB::table('voter_eligibility')->insertGetId([
            'voter_list_version_id' => $versionId, 'member_id' => $member->id, 'is_eligible' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $participation = [
            'election_id' => $post->election_id, 'election_position_id' => $post->id,
            'member_id' => $member->id, 'voter_eligibility_id' => $eligibilityId,
        ];

        DB::table('voter_participations')->insert($participation);

        $this->assertRejectedByDatabase(
            fn () => DB::table('voter_participations')->insert($participation),
            'A second participation in the same contest must be rejected.',
        );
    }

    public function test_ballot_option_must_belong_to_the_ballots_post(): void
    {
        $candidateA = Candidate::factory()->create();
        $candidateB = Candidate::factory()->create(); // a different election and post

        $optionA = $this->ballotOption($candidateA);
        $optionB = $this->ballotOption($candidateB);

        $ballot = fn (BallotOption $option, int $postId, int $electionId) => DB::table('ballot_records')->insert([
            'id' => BallotId::generate(), 'election_id' => $electionId, 'election_position_id' => $postId,
            'ballot_option_id' => $option->id, 'integrity_hash' => str_repeat('0', 64),
        ]);

        $ballot($optionA, $candidateA->election_position_id, $candidateA->election_id);
        $this->assertSame(1, BallotRecord::query()->count());

        $this->assertRejectedByDatabase(
            fn () => $ballot($optionB, $candidateA->election_position_id, $candidateA->election_id),
            'An option from another post must be rejected.',
        );
        $this->assertRejectedByDatabase(
            fn () => $ballot($optionA, $candidateA->election_position_id, $candidateB->election_id),
            'A post from another election must be rejected.',
        );
    }

    public function test_candidate_must_belong_to_the_ballot_options_post(): void
    {
        $candidate = Candidate::factory()->create();
        $otherPost = ElectionPosition::factory()->create(['election_id' => $candidate->election_id]);

        $this->assertRejectedByDatabase(fn () => DB::table('ballot_options')->insert([
            'election_id' => $candidate->election_id, 'election_position_id' => $otherPost->id,
            'candidate_id' => $candidate->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]), 'A candidate of another post must be rejected.');
    }

    public function test_status_enums_round_trip(): void
    {
        $nomination = Nomination::factory()->create(['status' => NominationStatus::UnderReview]);

        $this->assertSame(NominationStatus::UnderReview, $nomination->fresh()->status);
        $this->assertSame('under_review', DB::table('nominations')->where('id', $nomination->id)->value('status'));
    }

    private function ballotOption(Candidate $candidate): BallotOption
    {
        $id = DB::table('ballot_options')->insertGetId([
            'election_id' => $candidate->election_id, 'election_position_id' => $candidate->election_position_id,
            'candidate_id' => $candidate->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return BallotOption::query()->findOrFail($id);
    }
}
