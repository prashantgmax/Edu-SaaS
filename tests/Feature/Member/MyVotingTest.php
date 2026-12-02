<?php

namespace Tests\Feature\Member;

use App\Enums\ElectionStatus;
use App\Models\BallotOption;
use App\Models\BallotRecord;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\Position;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Models\VoterParticipation;
use App\Support\Ballot\BallotId;
use App\Support\Elections\MemberElections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SRS §6 / §11.2 and roadmap Phase 11: "My Voting" shows participation only —
 * never the choice — and only the member's own.
 */
class MyVotingTest extends TestCase
{
    use RefreshDatabase;

    private Election $election;

    private ElectionPosition $president;

    private ElectionPosition $secretary;

    private Member $member;

    private VoterListVersion $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->election = Election::factory()->create(['status' => ElectionStatus::VotingOpen, 'name_en' => 'National 2026']);
        $this->president = ElectionPosition::factory()->create(['election_id' => $this->election->id, 'position_id' => Position::factory()->create(['name_en' => 'President post']), 'sort_order' => 1]);
        $this->secretary = ElectionPosition::factory()->create(['election_id' => $this->election->id, 'position_id' => Position::factory()->create(['name_en' => 'Secretary post']), 'sort_order' => 2]);
        $this->list = $this->voterList($this->election, VoterListVersion::STATUS_FROZEN);
        $this->member = Member::factory()->approved()->create();
    }

    private function voterList(Election $election, string $status, int $version = 1): VoterListVersion
    {
        $list = (new VoterListVersion)->forceFill(['election_id' => $election->id, 'version_number' => $version, 'status' => $status, 'frozen_at' => $status === VoterListVersion::STATUS_FROZEN ? now() : null]);
        $list->save();

        return $list->fresh();
    }

    private function eligible(Member $member, ?VoterListVersion $list = null, bool $eligible = true): VoterEligibility
    {
        $entry = (new VoterEligibility)->forceFill(['voter_list_version_id' => ($list ?? $this->list)->id, 'member_id' => $member->id, 'is_eligible' => $eligible]);
        $entry->save();

        return $entry;
    }

    private function voted(Member $member, ElectionPosition $contest, VoterEligibility $entry, bool $hasVoted = true): VoterParticipation
    {
        $participation = (new VoterParticipation)->forceFill([
            'election_id' => $contest->election_id, 'election_position_id' => $contest->id, 'member_id' => $member->id, 'voter_eligibility_id' => $entry->id,
            'has_voted' => $hasVoted, 'voted_at' => $hasVoted ? '2026-11-30 05:06:07' : null, 'confirmation_reference_hash' => $hasVoted ? hash('sha256', random_bytes(8)) : null,
        ]);
        $participation->save();

        return $participation;
    }

    private function page(?Member $member = null): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(($member ?? $this->member)->user->fresh(), 'web')->get('/member/voting')->assertOk();
    }

    /**
     * @return array<string, bool> post name => voted
     */
    private function votes(Member $member): array
    {
        return MemberElections::voting($member)->mapWithKeys(fn (array $row) => [$row['position']->position->name_en => $row['voted']])->all();
    }

    public function test_shows_voted_and_not_voted_per_contest(): void
    {
        $entry = $this->eligible($this->member);
        $this->voted($this->member, $this->president, $entry);
        $this->voted($this->member, $this->secretary, $entry, hasVoted: false);

        $this->assertSame(['President post' => true, 'Secretary post' => false], $this->votes($this->member));
        $this->page()->assertSee('National 2026')->assertSee('President post')->assertSee('Secretary post')
            ->assertSeeInOrder([__('member.voting.voted'), __('member.voting.not_voted')]);
    }

    public function test_never_shows_the_choice_and_never_reads_the_ballot_box(): void
    {
        $entry = $this->eligible($this->member);
        $participation = $this->voted($this->member, $this->president, $entry);

        // Two candidates and real ballots in the same contest.
        $options = [];
        foreach (['Chosen Candidate', 'Rival Candidate'] as $i => $name) {
            $nomination = Nomination::factory()->approved()->create(['election_position_id' => $this->president->id, 'snapshot_member_name' => $name]);
            $candidate = Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $this->election->id, 'election_position_id' => $this->president->id, 'member_id' => $nomination->member_id]);
            Member::query()->whereKey($nomination->member_id)->update(['full_name' => $name]);
            $option = (new BallotOption)->forceFill(['election_id' => $this->election->id, 'election_position_id' => $this->president->id, 'candidate_id' => $candidate->id, 'display_order' => $i + 1]);
            $option->save();
            $options[] = $option;
        }
        $ballot = (new BallotRecord)->forceFill(['id' => BallotId::generate(), 'election_id' => $this->election->id, 'election_position_id' => $this->president->id, 'ballot_option_id' => $options[0]->id, 'integrity_hash' => hash('sha256', 'x')]);
        $ballot->save();

        DB::enableQueryLog();
        $html = $this->page()->getContent();
        $sql = strtolower(implode("\n", array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();

        foreach (['ballot', 'candidates', 'election_results', 'confirmation_reference_hash', 'voted_at'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $sql, "My Voting must not read {$forbidden}.");
        }
        foreach (['Chosen Candidate', 'Rival Candidate', (string) $ballot->id, (string) $participation->confirmation_reference_hash, '05:06', '10:36'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
    }

    public function test_the_code_behind_the_page_does_not_know_the_ballot_side(): void
    {
        foreach (['app/Support/Elections/MemberElections.php', 'app/Http/Controllers/Member/RecordsController.php', 'resources/views/member/voting/index.blade.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/BallotRecord|BallotOption|ballot_records|ballot_options|ballotOption|candidate/i', (string) file_get_contents(base_path($file)), $file);
        }
    }

    public function test_only_the_members_own_participation(): void
    {
        $other = Member::factory()->approved()->create();
        $this->voted($other, $this->president, $this->eligible($other));
        $this->eligible($this->member);

        $this->assertSame(['President post' => false, 'Secretary post' => false], $this->votes($this->member));
        $this->assertSame(['President post' => true, 'Secretary post' => false], $this->votes($other));

        $outsider = Member::factory()->approved()->create();
        $this->assertSame([], $this->votes($outsider));
        $this->page($outsider)->assertSee(__('member.voting.empty'))->assertDontSee('National 2026');
        $this->page(Member::factory()->approved()->create())->assertDontSee('National 2026');
    }

    public function test_only_the_frozen_list_counts(): void
    {
        $this->eligible($this->member, eligible: false);
        $this->assertSame([], $this->votes($this->member));

        $draftElection = Election::factory()->create(['status' => ElectionStatus::VotingOpen]);
        ElectionPosition::factory()->create(['election_id' => $draftElection->id]);
        foreach ([VoterListVersion::STATUS_DRAFT, VoterListVersion::STATUS_PUBLISHED, VoterListVersion::STATUS_SUPERSEDED] as $i => $status) {
            $this->eligible($this->member, $this->voterList($draftElection, $status, $i + 1));
        }
        $this->assertSame([], $this->votes($this->member));
    }

    public function test_nothing_is_shown_before_voting_starts(): void
    {
        $this->eligible($this->member);
        foreach (ElectionStatus::cases() as $status) {
            $this->election->forceFill(['status' => $status])->save();
            $this->assertSame(in_array($status, MemberElections::VOTING_STARTED, true) ? 2 : 0, MemberElections::voting($this->member)->count(), $status->value);
        }
    }

    public function test_a_vote_already_cast_stays_visible_after_a_list_amendment(): void
    {
        $entry = $this->eligible($this->member);
        $this->voted($this->member, $this->president, $entry);
        $this->list->forceFill(['status' => VoterListVersion::STATUS_SUPERSEDED])->save();
        $this->eligible($this->member, $this->voterList($this->election, VoterListVersion::STATUS_FROZEN, 2), eligible: false);

        $this->assertSame(['President post' => true], $this->votes($this->member));
    }
}
