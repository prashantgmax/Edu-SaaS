<?php

namespace Tests\Feature\Elections;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionRule;
use App\Models\Nomination;
use App\Models\Position;
use App\Models\User;
use App\Services\Admin\AssignmentService;
use App\Support\Elections\ElectionRules;
use Database\Seeders\ElectionReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 13: positions and seats, election rules (SRS §8.3).
 */
class ElectionConfigurationTest extends TestCase
{
    use BuildsElections, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->seed(ElectionReferenceSeeder::class);
        $this->admin = $this->superAdmin();
        $this->election = $this->draftElection(['code' => 'NEC-2027'], withPosts: false);
    }

    private function position(string $code = Position::NATIONAL_PRESIDENT): Position
    {
        return Position::query()->where('code', $code)->sole();
    }

    private function add(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->asAdmin($this->admin)->post("/admin/elections/{$this->election->id}/positions", array_replace(['position_id' => $this->position()->id, 'seats' => 1, 'max_selections' => 1, 'sort_order' => 1], $overrides));
    }

    private function officer(?Election $for = null): User
    {
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($for ?? $this->election, $officer, $this->admin);

        return $officer->fresh();
    }

    // ---- Posts and seats ----------------------------------------------------------

    public function test_the_three_srs_posts_are_available_at_national_level(): void
    {
        $this->asAdmin($this->admin)->get("/admin/elections/{$this->election->id}")->assertOk()
            ->assertSeeInOrder(['National President', 'Vice President', 'General Secretary']);
        $this->assertSame(3, Position::query()->count());
    }

    public function test_add_update_and_remove_a_post(): void
    {
        $this->add()->assertSessionHas('status', __('elections.positions.added'));
        $contest = ElectionPosition::query()->sole();
        $this->assertSame([$this->election->id, 1, 1], [$contest->election_id, $contest->seats, $contest->max_selections]);

        $this->put("/admin/elections/{$this->election->id}/positions/{$contest->id}", ['seats' => 3, 'max_selections' => 2, 'sort_order' => 5])->assertSessionHas('status', __('elections.positions.updated'));
        $this->assertSame([3, 2, 5], array_values($contest->fresh()->only(['seats', 'max_selections', 'sort_order'])));

        $this->delete("/admin/elections/{$this->election->id}/positions/{$contest->id}")->assertSessionHas('status', __('elections.positions.removed'));
        $this->assertSame(0, ElectionPosition::query()->count());

        $logs = AdminActivityLog::query()->where('action', 'like', 'election.position_%')->orderBy('id')->get();
        $this->assertSame(['election.position_added', 'election.position_updated', 'election.position_removed'], $logs->pluck('action')->all());
        $this->assertEquals(['post' => 'national_president', 'seats' => 1, 'max_selections' => 1, 'sort_order' => 1], $logs[1]->old_value);
        $this->assertEquals(['post' => 'national_president', 'seats' => 3, 'max_selections' => 2, 'sort_order' => 5], $logs[1]->new_value);
        $this->assertSame([$this->election->id], $logs->pluck('election_id')->unique()->all());
    }

    public function test_seats_have_no_default_and_selections_never_exceed_seats(): void
    {
        foreach ([['seats' => ''], ['seats' => 0], ['seats' => -1], ['seats' => 256], ['seats' => '1.5'], ['max_selections' => 0], ['max_selections' => 2], ['sort_order' => -1], ['position_id' => 999], ['position_id' => '']] as $bad) {
            $this->add($bad)->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(0, ElectionPosition::query()->count());

        $this->add(['seats' => 2, 'max_selections' => 2])->assertSessionHasNoErrors();
        $contest = ElectionPosition::query()->sole();
        $this->put("/admin/elections/{$this->election->id}/positions/{$contest->id}", ['seats' => 1, 'max_selections' => 2, 'sort_order' => 1])->assertSessionHasErrors('max_selections');
        $this->assertSame(2, $contest->fresh()->seats);
    }

    public function test_a_post_is_added_once_and_only_active_ones_of_the_same_level(): void
    {
        $this->add();
        $this->add()->assertSessionHas('error', __('elections.errors.position_taken'));

        $vice = $this->position(Position::VICE_PRESIDENT);
        $vice->forceFill(['is_active' => false])->save();
        $this->add(['position_id' => $vice->id])->assertSessionHas('error', __('elections.errors.position_unavailable'));
        $this->assertSame(1, ElectionPosition::query()->count());
    }

    public function test_posts_of_another_election_do_not_exist_here(): void
    {
        $other = $this->draftElection(['code' => 'OTHER-1']);
        $foreign = $other->positions()->first();
        $this->asAdmin($this->admin)->put("/admin/elections/{$this->election->id}/positions/{$foreign->id}", ['seats' => 5, 'max_selections' => 1, 'sort_order' => 1])->assertNotFound();
        $this->delete("/admin/elections/{$this->election->id}/positions/{$foreign->id}")->assertNotFound();
        $this->assertSame(1, $foreign->fresh()->seats);
    }

    public function test_posts_are_locked_after_publication(): void
    {
        $this->add();
        $contest = ElectionPosition::query()->sole();
        foreach (array_slice(ElectionStatus::cases(), 1) as $status) {
            $this->inStatus($this->election, $status);
            $this->add(['position_id' => $this->position(Position::VICE_PRESIDENT)->id])->assertSessionHas('error', __('elections.errors.locked'));
            $this->put("/admin/elections/{$this->election->id}/positions/{$contest->id}", ['seats' => 9, 'max_selections' => 1, 'sort_order' => 1])->assertSessionHas('error', __('elections.errors.locked'));
            $this->delete("/admin/elections/{$this->election->id}/positions/{$contest->id}")->assertSessionHas('error', __('elections.errors.locked'));
            $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertDontSee(route('admin.elections.positions.store', $this->election));
        }
        $this->assertSame([1], ElectionPosition::query()->pluck('seats')->all());
    }

    public function test_even_configured_otherwise_posts_lock_when_nominations_open(): void
    {
        config(['elections.locks.positions' => 'archived']);
        $this->inStatus($this->election, ElectionStatus::Published);
        $this->add()->assertSessionHas('status', __('elections.positions.added'));
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $this->add(['position_id' => $this->position(Position::VICE_PRESIDENT)->id])->assertSessionHas('error', __('elections.errors.locked'));
    }

    public function test_a_post_with_nominations_or_candidates_is_not_removed(): void
    {
        $this->add();
        $contest = ElectionPosition::query()->sole();
        $nomination = Nomination::factory()->approved()->create(['election_position_id' => $contest->id]);
        $this->delete("/admin/elections/{$this->election->id}/positions/{$contest->id}")->assertSessionHas('error', __('elections.errors.position_in_use'));

        Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $this->election->id, 'election_position_id' => $contest->id, 'member_id' => $nomination->member_id]);
        $this->delete("/admin/elections/{$this->election->id}/positions/{$contest->id}")->assertSessionHas('error', __('elections.errors.position_in_use'));
        $this->assertSame(1, ElectionPosition::query()->count());
    }

    // ---- Rules ----------------------------------------------------------------------

    private function saveRules(array $rules, array $posts = []): \Illuminate\Testing\TestResponse
    {
        return $this->asAdmin($this->admin)->put("/admin/elections/{$this->election->id}/rules", ['rules' => $rules, 'posts' => $posts]);
    }

    public function test_undecided_rules_use_the_recorded_interim_answers(): void
    {
        foreach ([
            'candidate_eligibility' => null, 'allow_multiple_posts' => false, 'ballot_order' => 'alphabetical', 'abstain_allowed' => false,
            'voter_min_membership_months' => null, 'voter_cutoff_at' => null, 'candidates_may_vote' => true, 'tie_breaking' => null,
            'voter_validity_required' => null, 'voter_fee_check' => null,
        ] as $key => $default) {
            $this->assertSame($default, ElectionRules::value($this->election, $key), $key);
            $this->assertFalse(ElectionRules::isDecided($this->election, $key));
        }
        $this->assertCount(10, ElectionRules::CATALOG, 'Nothing is invented.');
        $this->asAdmin($this->admin)->get("/admin/elections/{$this->election->id}/rules")->assertOk()->assertSee(__('elections.rules.undecided'));
    }

    public function test_rules_are_saved_read_and_cleared(): void
    {
        $this->saveRules([
            'candidate_eligibility' => ['en' => "Five years\nof membership", 'hi' => 'पाँच वर्ष'], 'allow_multiple_posts' => '1', 'ballot_order' => 'random', 'abstain_allowed' => '0',
            'voter_min_membership_months' => '0', 'voter_cutoff_at' => '2027-02-01T01:00', 'candidates_may_vote' => '0', 'tie_breaking' => ['en' => 'As adopted', 'hi' => ''],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', __('elections.rules_saved'));

        $this->assertEquals(['en' => "Five years\nof membership", 'hi' => 'पाँच वर्ष'], ElectionRules::value($this->election, 'candidate_eligibility'));
        foreach (['allow_multiple_posts' => true, 'ballot_order' => 'random', 'abstain_allowed' => false, 'voter_min_membership_months' => 0, 'voter_cutoff_at' => '2027-01-31T19:30:00Z', 'candidates_may_vote' => false] as $key => $value) {
            $this->assertSame($value, ElectionRules::value($this->election, $key), $key);
            $this->assertTrue(ElectionRules::isDecided($this->election, $key), $key);
        }
        $this->assertSame(8, AdminActivityLog::query()->where('action', 'election.rule_set')->count());
        $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertSee('Five years')->assertSee('01-02-2027 01:00 AM')->assertSee(__('elections.rules.ballot_orders.random'));
        $this->get("/admin/elections/{$this->election->id}/rules")->assertOk()->assertSee('2027-02-01T01:00')->assertSee('As adopted');

        // Saving the same again changes nothing.
        $this->saveRules(['ballot_order' => 'random', 'abstain_allowed' => '0']);
        $this->assertSame(8, AdminActivityLog::query()->where('action', 'like', 'election.rule_%')->count());

        // Cleared = not decided again.
        $this->saveRules(['ballot_order' => '', 'candidates_may_vote' => '', 'tie_breaking' => ['en' => ' ', 'hi' => '']]);
        $this->assertSame(['alphabetical', true, null], [ElectionRules::value($this->election, 'ballot_order'), ElectionRules::value($this->election, 'candidates_may_vote'), ElectionRules::value($this->election, 'tie_breaking')]);
        $cleared = AdminActivityLog::query()->where('action', 'election.rule_cleared')->orderBy('id')->get();
        $this->assertSame(3, $cleared->count());
        $this->assertSame(['ballot_order', 'random'], [$cleared[0]->old_value['rule'], $cleared[0]->old_value['value']]);
    }

    public function test_candidate_eligibility_can_be_given_per_post(): void
    {
        $this->add();
        $contest = ElectionPosition::query()->sole();
        $this->saveRules([], [$contest->id => ['en' => 'For the president', 'hi' => 'अध्यक्ष के लिए']])->assertSessionHasNoErrors();

        $this->assertEquals(['en' => 'For the president', 'hi' => 'अध्यक्ष के लिए'], ElectionRules::value($this->election, 'candidate_eligibility', $contest->id));
        $this->assertNull(ElectionRules::value($this->election, 'candidate_eligibility'));
        $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertSee('For the president');

        $foreign = $this->draftElection(['code' => 'OTHER-1'])->positions()->first();
        $this->saveRules([], [$foreign->id => ['en' => 'Smuggled', 'hi' => '']])->assertNotFound();
        $this->assertSame(1, ElectionRule::query()->count());
    }

    public function test_invalid_rules_are_refused(): void
    {
        foreach ([
            'allow_multiple_posts' => 'maybe', 'ballot_order' => 'by_fee', 'voter_min_membership_months' => '-1', 'abstain_allowed' => '2',
            'voter_cutoff_at' => 'soon', 'voter_fee_check' => 'alphabetical', 'voter_validity_required' => 'x', 'tie_breaking' => 'lottery', 'candidate_eligibility' => ['en' => str_repeat('x', 5001)],
        ] as $key => $value) {
            $this->saveRules([$key => $value])->assertSessionHasErrors();
        }
        $this->saveRules(['nota_allowed' => '1'])->assertSessionHasErrors('rules');
        $this->saveRules(['tie_breaking' => ['en' => 'x', 'fr' => 'y']])->assertSessionHasErrors();
        $this->assertSame(0, ElectionRule::query()->count());
    }

    public function test_rules_lock_step_by_step(): void
    {
        $values = [
            'candidate_eligibility' => ['en' => 'x', 'hi' => ''], 'allow_multiple_posts' => '1', 'ballot_order' => 'manual', 'abstain_allowed' => '1',
            'voter_min_membership_months' => '6', 'voter_cutoff_at' => '2027-02-01T01:00', 'candidates_may_vote' => '0', 'tie_breaking' => ['en' => 'x', 'hi' => ''],
        ];
        $lockedFrom = [
            'candidate_eligibility' => ElectionStatus::NominationOpen, 'allow_multiple_posts' => ElectionStatus::NominationOpen,
            'ballot_order' => ElectionStatus::FinalCandidatesPublished, 'abstain_allowed' => ElectionStatus::FinalCandidatesPublished,
            'voter_min_membership_months' => ElectionStatus::VotingOpen, 'voter_cutoff_at' => ElectionStatus::VotingOpen, 'candidates_may_vote' => ElectionStatus::VotingOpen,
            'tie_breaking' => ElectionStatus::VotingOpen,
        ];
        foreach (ElectionStatus::cases() as $status) {
            $this->inStatus($this->election, $status);
            foreach ($values as $key => $value) {
                $response = $this->saveRules([$key => $value]);
                if ($status->reached($lockedFrom[$key])) {
                    $response->assertSessionHas('error', __('elections.errors.locked'));
                    $this->assertFalse(ElectionRules::isDecided($this->election, $key), $key.' in '.$status->value);
                } else {
                    $response->assertSessionHas('status', __('elections.rules_saved'));
                    ElectionRule::query()->delete();
                }
            }
        }
    }

    public function test_rules_are_saved_all_or_nothing(): void
    {
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $this->saveRules(['ballot_order' => 'manual', 'allow_multiple_posts' => '1'])->assertSessionHas('error', __('elections.errors.locked'));
        $this->assertSame(0, ElectionRule::query()->count());
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'election.rule_set')->count());

        // Locked rules sent unchanged are not a problem.
        ElectionRule::query()->getQuery()->insert(['election_id' => $this->election->id, 'rule_key' => 'allow_multiple_posts', 'value' => 'true', 'created_at' => now(), 'updated_at' => now()]);
        $this->saveRules(['ballot_order' => 'manual', 'allow_multiple_posts' => '1'])->assertSessionHas('status', __('elections.rules_saved'));
    }

    // ---- Permission and scope ------------------------------------------------------------

    public function test_posts_and_rules_need_their_permission_and_the_assignment(): void
    {
        $this->add();
        $contest = ElectionPosition::query()->sole();
        $attempts = function (User $user) use ($contest): array {
            $base = "/admin/elections/{$this->election->id}";

            return [
                $this->asAdmin($user)->post("{$base}/positions", ['position_id' => $this->position(Position::VICE_PRESIDENT)->id, 'seats' => 1, 'max_selections' => 1, 'sort_order' => 1])->getStatusCode(),
                $this->put("{$base}/positions/{$contest->id}", ['seats' => 1, 'max_selections' => 1, 'sort_order' => 2])->getStatusCode(),
                $this->get("{$base}/rules")->getStatusCode(),
                $this->put("{$base}/rules", ['rules' => ['ballot_order' => 'manual']])->getStatusCode(),
                $this->delete("{$base}/positions/{$contest->id}")->getStatusCode(),
            ];
        };

        foreach ([$this->electionOfficer(), $this->officer($this->draftElection(['code' => 'OTHER-1'])), $this->verificationOfficer()] as $user) {
            $this->assertSame([403, 403, 403, 403, 403], $attempts($user));
        }
        $this->assertSame(0, ElectionRule::query()->count());
        $this->assertSame([302, 302, 200, 302, 302], $attempts($this->officer()));
        $this->assertSame('manual', ElectionRules::value($this->election, 'ballot_order'));

        $officer = $this->officer();
        $officer->role->permissions()->detach(\App\Models\Permission::query()->whereIn('slug', ['positions.manage', 'election_rules.manage'])->pluck('id'));
        $this->asAdmin($officer)->get("/admin/elections/{$this->election->id}/rules")->assertForbidden();
        $this->post("/admin/elections/{$this->election->id}/positions", [])->assertForbidden();
    }
}
