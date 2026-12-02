<?php

namespace Tests\Concerns;

use App\Enums\ElectionStatus;
use App\Enums\OtpPurpose;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\OtpVerification;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Auth\StepUpVerificationService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Voters\VoterListService;
use App\Services\Voting\BallotCastService;
use App\Services\Voting\BallotPaper;
use App\Services\Voting\Voter\VotingSessionService;
use Illuminate\Support\Facades\DB;

/**
 * An election with open voting. Use with BuildsElections.
 *
 * Ballot options get large, recognisable ids so that a test can look for them
 * where no choice may ever appear.
 */
trait BuildsVoting
{
    protected Election $election;

    protected ElectionPosition $president;

    protected ElectionPosition $secretary;

    protected VoterListVersion $list;

    /** @var list<Member> */
    protected array $voters = [];

    /** @var array<int, list<int>> contest id => ballot option ids */
    protected array $options = [];

    protected function openVoting(int $voters = 2, int $candidates = 3): void
    {
        $this->election = $this->inStatus($this->draftElection(), ElectionStatus::FinalCandidatesPublished);
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->putOnBallot($this->president, 900000017, $candidates);
        $this->putOnBallot($this->secretary, 910000019, $candidates);

        $this->voters = $voters === 0 ? [] : Member::factory()->count($voters)->approved()->create()->all();
        $this->frozenList($this->election, $this->voters);

        $this->travelTo($this->election->voting_starts_at->addMinute());
        app(ElectionLifecycle::class)->advance($this->election);
        $this->election->refresh();
        $this->assertSame(ElectionStatus::VotingOpen, $this->election->status);
        config(['voting.idle_minutes' => 1000000]); // tests travel; the idle time has its own tests
    }

    protected function putOnBallot(ElectionPosition $contest, int $firstId, int $candidates): void
    {
        $this->options[$contest->id] = [];
        for ($i = 0; $i < $candidates; $i++) {
            $nomination = Nomination::factory()->approved()->create(['election_position_id' => $contest->id, 'snapshot_member_name' => $this->nominee($contest, $i), 'snapshot_membership_id' => 'MEM-'.$contest->id.'-'.chr(65 + $i)]);
            $candidate = Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $contest->election_id, 'election_position_id' => $contest->id, 'member_id' => $nomination->member_id, 'published_at' => now()]);
            DB::table('ballot_options')->insert(['id' => $firstId + $i * 10, 'election_id' => $contest->election_id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'display_order' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->options[$contest->id][] = $firstId + $i * 10;
        }
    }

    /**
     * Name of the n-th candidate of a contest.
     */
    protected function nominee(ElectionPosition $contest, int $i): string
    {
        return 'Nominee '.['Alpha', 'Beta', 'Gamma', 'Delta'][$i].' '.(isset($this->president) && $contest->is($this->president) ? 'P' : 'S');
    }

    /**
     * @param  list<Member>  $members
     */
    protected function frozenList(Election $election, array $members): void
    {
        $this->list = (new VoterListVersion)->forceFill(['election_id' => $election->id, 'version_number' => 1, 'status' => VoterListVersion::STATUS_FROZEN, 'frozen_at' => now(), 'eligible_count' => count($members)]);
        $this->list->save();
        foreach ($members as $member) {
            $this->addToList($member);
        }
        $this->list->forceFill(['content_hash' => VoterListService::hash($this->list->fresh())])->save();
    }

    protected function addToList(Member $member, bool $eligible = true): VoterEligibility
    {
        $entry = (new VoterEligibility)->forceFill(['voter_list_version_id' => $this->list->id, 'member_id' => $member->id, 'is_eligible' => $eligible, 'exclusion_reason' => $eligible ? null : 'membership_expired']);
        $entry->save();

        return $entry;
    }

    /**
     * A real step-up code, issued and verified.
     */
    protected function stepUp(User $user, ?Election $election = null): OtpVerification
    {
        $id = ($election ?? $this->election)->id;
        $service = app(StepUpVerificationService::class);
        $service->start($user, VotingSessionService::SCOPE, $id, '203.0.113.9');

        return $service->verify($user, (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp), VotingSessionService::SCOPE, $id);
    }

    protected function sessionFor(Member $member): string
    {
        return app(VotingSessionService::class)->open($member->user, $member, $this->election, $this->stepUp($member->user), '203.0.113.9', 'Test browser')['token'];
    }

    /**
     * @param  array<int, int>  $choices
     * @return array<int, string>
     */
    protected function castVote(Member $member, array $choices, ?string $token = null): array
    {
        $token ??= $this->sessionFor($member);

        return app(BallotCastService::class)->cast($this->election, $member, $member->user, $token, new BallotPaper($choices), bin2hex(random_bytes(32)))->references;
    }

    protected function closeVoting(): void
    {
        $this->travelTo($this->election->voting_ends_at);
        app(ElectionLifecycle::class)->advance($this->election);
        $this->election->refresh();
        $this->assertSame(ElectionStatus::VotingClosed, $this->election->status);
    }

    /**
     * @return array{ballots: int, voted: int, rows: int}
     */
    protected function stored(): array
    {
        return [
            'ballots' => DB::table('ballot_records')->count(),
            'voted' => DB::table('voter_participations')->where('has_voted', true)->count(),
            'rows' => DB::table('voter_participations')->count(),
        ];
    }
}
