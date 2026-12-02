<?php

namespace Tests\Feature\Voters;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Jobs\GenerateVoterList;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Voters\VoterListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 16: voter list generation, versions, scope, large lists and
 * what a member sees.
 */
class VoterListGenerationTest extends TestCase
{
    use BuildsElections, BuildsVoters, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private User $officer;

    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->election = $this->electionWithRules(['code' => 'NEC-2027', 'name_en' => 'National 2027']);
        $this->officer = $this->assignedOfficer($this->election, $this->admin);
    }

    /**
     * @return list<string>
     */
    private function blockers(?Election $election = null): array
    {
        return array_map(fn (string $key): string => substr($key, strlen('voters.blockers.')), array_column(VoterListService::generationBlockers(($election ?? $this->election)->fresh()), 'key'));
    }

    private function url(string $path = ''): string
    {
        return "/admin/elections/{$this->election->id}/voters{$path}";
    }

    private function assertDenied(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected {$key}.");
        } catch (AdminActionDenied $e) {
            $this->assertSame($key, $e->messageKey);
        }
    }

    // ---- Content --------------------------------------------------------------------

    public function test_the_list_holds_every_member_with_the_result_of_the_rules(): void
    {
        $eligible = $this->voter('A eligible', ['membership_id' => 'MEM-000001']);
        $this->suspend($this->voter('B suspended now'), '2027-01-25 00:00:00');
        $expired = $this->voter('C expired');
        $expired->forceFill(['status' => MembershipStatus::Expired])->save();
        $unpaid = Member::factory()->approved()->create(['full_name' => 'D unpaid']);
        $this->statusAt($unpaid, MembershipStatus::Approved, '2026-01-10 06:00:00');
        $this->period($unpaid, '2026-01-10', '2027-12-31', '500.00');
        $paid = Member::factory()->approved()->create(['full_name' => 'E paid']);
        $this->statusAt($paid, MembershipStatus::Approved, '2026-01-10 06:00:00');
        $this->period($paid, '2026-01-10', '2027-12-31', '500.00', 'initial', PaymentStatus::Paid);
        $this->voter('F too new', [], '2026-12-01');
        $this->voter('G lapsed', [], '2026-01-10', '2027-01-09');
        // Suspended on the cut-off day, reactivated later.
        $back = $this->voter('H back again');
        $this->statusAt($back, MembershipStatus::Suspended, '2027-01-15 06:00:00');
        $this->statusAt($back, MembershipStatus::Approved, '2027-01-25 06:00:00');
        // Suspended and reactivated before it.
        $earlier = $this->voter('I back in time');
        $this->statusAt($earlier, MembershipStatus::Suspended, '2026-05-01 06:00:00');
        $this->statusAt($earlier, MembershipStatus::Approved, '2026-06-01 06:00:00');
        // To the second: 00:00 in India is still "on the cut-off".
        $second = $this->voter('J same second');
        $this->statusAt($second, MembershipStatus::Suspended, '2027-01-20 18:30:00');
        $this->statusAt($second, MembershipStatus::Approved, '2027-01-22 06:00:00');
        $after = $this->voter('K second after');
        $this->statusAt($after, MembershipStatus::Suspended, '2027-01-20 18:30:01');
        $this->statusAt($after, MembershipStatus::Approved, '2027-01-22 06:00:00');
        // Not members.
        Member::factory()->create(['full_name' => 'Draft', 'status' => MembershipStatus::Draft]);
        Member::factory()->create(['full_name' => 'Applicant', 'status' => MembershipStatus::PendingVerification, 'registration_reference' => 'REG-X']);
        Member::factory()->create(['full_name' => 'Rejected', 'status' => MembershipStatus::Rejected]);

        $this->asAdmin($this->officer)->post($this->url())->assertSessionHas('status', __('voters.generated', ['number' => 1]));
        $version = VoterListVersion::query()->sole();
        $this->assertSame([
            'A eligible' => null, 'B suspended now' => 'suspended', 'C expired' => 'expired', 'D unpaid' => 'fee_not_paid', 'E paid' => null, 'F too new' => 'duration_too_short',
            'G lapsed' => 'validity_ended', 'H back again' => 'not_member_on_cutoff', 'I back in time' => null, 'J same second' => 'not_member_on_cutoff', 'K second after' => null,
        ], $this->entries($version));
        $this->assertSame([1, 'draft', 4, 7, $this->officer->id], [$version->version_number, $version->status, $version->eligible_count, $version->excluded_count, $version->generated_by_user_id]);
        $this->assertNotNull($version->generated_at);
        $this->assertEquals(['voter_cutoff_at' => $this->cutoff, 'voter_min_membership_months' => 6, 'voter_validity_required' => true, 'voter_fee_check' => 'current_period', 'candidates_may_vote' => true], $version->rules_snapshot);
        $this->assertTrue(VoterListService::isIntact($version));
        $this->assertSame(['MEM-000001', 'A eligible'], array_values(VoterEligibility::query()->where('member_id', $eligible->id)->sole()->only(['snapshot_membership_id', 'snapshot_member_name'])));

        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'voter_list.generated')->sole();
            $this->assertSame([$this->officer->id, $this->election->id, 4, 7], [$entry->actor_user_id, $entry->election_id, $entry->new_value['eligible'], $entry->new_value['excluded']]);
        }
        $this->get($this->url("/{$version->id}"))->assertOk()->assertSee('A eligible')->assertSee(__('voters.reasons.fee_not_paid'))->assertSee($version->content_hash)->assertDontSee('Applicant');
    }

    public function test_candidates_are_left_out_only_if_the_rule_says_so(): void
    {
        $candidate = $this->voter('Candidate');
        $this->voter('Other');
        $withdrawn = $this->voter('Withdrawn');
        foreach ([[$candidate, 'approved'], [$withdrawn, 'withdrawn']] as [$member, $status]) {
            $nomination = Nomination::factory()->approved()->create(['election_position_id' => $this->election->positions()->first()->id, 'member_id' => $member->id]);
            Candidate::factory()->create(['nomination_id' => $nomination->id, 'status' => $status]);
        }
        $this->assertSame(['Candidate' => null, 'Other' => null, 'Withdrawn' => null], $this->entries($this->generate($this->election, $this->officer)), 'BD-20: candidates vote unless decided otherwise.');

        $this->decideRules($this->election, ['candidates_may_vote' => false]);
        $this->assertSame(['Candidate' => 'candidate', 'Other' => null, 'Withdrawn' => null], $this->entries($this->generate($this->election, $this->officer)));

        // Who is a candidate must be final.
        foreach ([ElectionStatus::Published, ElectionStatus::Scrutiny, ElectionStatus::WithdrawalPeriod] as $status) {
            $this->inStatus($this->election, $status);
            $this->assertSame(['candidates_not_final'], $this->blockers());
        }
        // A candidate of another election votes here.
        $other = $this->electionWithRules([], ['candidates_may_vote' => false]);
        $this->assertNull($this->entries($this->generate($other, $this->admin))['Candidate']);
    }

    // ---- When -------------------------------------------------------------------------

    public function test_nothing_is_generated_while_a_rule_is_undecided(): void
    {
        $this->voter();
        foreach (['voter_cutoff_at', 'voter_min_membership_months', 'voter_validity_required', 'voter_fee_check'] as $rule) {
            $this->decideRules($this->election, [$rule => null]);
            $this->assertSame(['rule_missing'], $this->blockers(), $rule);
            $this->assertDenied('voters.blockers.rule_missing', fn () => $this->generate($this->election, $this->officer));
            $this->asAdmin($this->officer)->get($this->url())->assertOk()->assertSee(__('voters.blockers.rule_missing', ['rule' => __('elections.rules.'.$rule)]))->assertDontSee(__('voters.generate_confirm'));
            $this->post($this->url())->assertSessionHas('error', __('voters.blockers.rule_missing', ['rule' => __('elections.rules.'.$rule)]));
        }
        $this->decideRules($this->election, ['voter_min_membership_months' => 0, 'voter_validity_required' => false]);
        $this->assertSame([], $this->blockers(), '0 and "no" are decisions.');
        $this->get($this->url())->assertOk()->assertSee(__('elections.rules.undecided_default', ['value' => __('elections.rules.yes')]));
        $this->assertSame(0, VoterListVersion::query()->count());
    }

    public function test_only_between_publication_and_voting_and_after_the_cut_off(): void
    {
        $this->voter();
        foreach (ElectionStatus::cases() as $status) {
            $this->inStatus($this->election, $status);
            $possible = $status->reached(ElectionStatus::Published) && ! $status->reached(ElectionStatus::VotingOpen);
            $this->assertSame($possible ? [] : ['election_status'], $this->blockers(), $status->value);
        }
        $this->inStatus($this->election, ElectionStatus::Scrutiny);
        $this->travelTo('2027-01-20 18:29:59');
        $this->assertSame(['cutoff_in_future'], $this->blockers());
        $this->travelTo('2027-01-20 18:30:00');
        $this->assertSame([], $this->blockers());
    }

    public function test_every_generation_is_a_new_version_and_replaces_the_earlier_ones(): void
    {
        $this->voter('First');
        $one = $this->generate($this->election, $this->officer);
        $before = [$one->content_hash, $this->entries($one)];
        $this->voter('Second');
        $checker = $this->assignedOfficer($this->election, $this->admin);
        $two = $this->advanceList($this->generate($this->election, $this->officer), 'published', $this->officer, $checker);
        $three = $this->generate($this->election, $this->officer);

        $this->assertSame([[1, 'superseded'], [2, 'superseded'], [3, 'draft']], VoterListVersion::query()->orderBy('version_number')->get()->map(fn ($v) => [$v->version_number, $v->status])->all());
        $this->assertSame($before, [$one->fresh()->content_hash, $this->entries($one)], 'The earlier list is kept as it was.');
        $this->assertTrue(VoterListService::isIntact($one->fresh()));
        $this->assertNotSame($two->content_hash, $three->content_hash, 'The version is part of the check value.');
        $this->assertSame([1, 2], AdminActivityLog::query()->where('action', 'voter_list.generated')->orderBy('id')->get()->map(fn ($l) => $l->new_value['superseded_versions'])->flatten()->all());
        $this->asAdmin($this->officer)->get($this->url())->assertOk()->assertSee(__('voters.statuses.superseded'))->assertSee(__('voters.statuses.draft'));

        $this->advanceList($three, 'frozen', $this->officer, $checker);
        $this->assertSame(['already_frozen'], $this->blockers());
        $this->assertDenied('voters.blockers.already_frozen', fn () => $this->generate($this->election, $this->officer));
    }

    public function test_two_generations_at_the_same_moment_make_one_list(): void
    {
        $this->voter();
        $first = true;
        VoterListVersion::creating(function (VoterListVersion $version) use (&$first): void {
            if ($first) {
                $first = false;
                // The other one was faster.
                DB::table('voter_list_versions')->insert(['election_id' => $version->election_id, 'version_number' => $version->version_number, 'status' => 'superseded', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->assertDenied('voters.errors.already_generating', fn () => $this->generate($this->election, $this->officer));
        VoterListVersion::flushEventListeners();
        $this->assertSame(0, VoterEligibility::query()->count());
    }

    // ---- Who -----------------------------------------------------------------------------

    public function test_unassigned_officers_are_blocked(): void
    {
        $this->voter();
        $version = $this->generate($this->election, $this->officer);
        $elsewhere = $this->assignedOfficer($this->electionWithRules(), $this->admin);
        $former = $this->assignedOfficer($this->election, $this->admin);
        app(AssignmentService::class)->revoke(AdminAssignment::query()->where('user_id', $former->id)->sole(), $this->admin);

        foreach ([$this->electionOfficer(), $elsewhere, $former, $this->verificationOfficer()] as $user) {
            $this->asAdmin($user);
            foreach (['', "/{$version->id}", "/{$version->id}/compare/{$version->id}"] as $path) {
                $this->get($this->url($path))->assertForbidden();
            }
            $this->post($this->url())->assertForbidden();
            foreach (['approve', 'publish', 'freeze', 'amend', 'export'] as $action) {
                $this->post($this->url("/{$version->id}/{$action}"), ['reason' => 'x', 'format' => 'csv', 'scope' => 'all'])->assertForbidden();
            }
        }
        $this->app['auth']->forgetGuards();
        $this->get($this->url())->assertRedirect(route('admin.login'));
        $this->assertSame(1, VoterListVersion::query()->count());
    }

    public function test_a_list_of_another_election_does_not_exist_here(): void
    {
        $this->voter();
        $other = $this->electionWithRules();
        $foreign = $this->generate($other, $this->admin);
        $own = $this->generate($this->election, $this->admin);
        $this->asAdmin($this->admin);
        foreach ([["/{$foreign->id}"], ["/{$foreign->id}/compare/{$own->id}"], ["/{$own->id}/compare/{$foreign->id}"]] as [$path]) {
            $this->get($this->url($path))->assertNotFound();
        }
        foreach (['approve', 'publish', 'freeze', 'amend', 'export'] as $action) {
            $this->post($this->url("/{$foreign->id}/{$action}"), ['reason' => 'x', 'format' => 'csv', 'scope' => 'all'])->assertNotFound();
        }
        $this->post($this->url("/{$own->id}/delete"), ['reason' => 'x'])->assertNotFound();
    }

    // ---- Large lists --------------------------------------------------------------------------

    public function test_a_large_membership(): void
    {
        $this->voter('First');
        $plan = \App\Models\MembershipPlan::query()->first();
        $snapshot = collect($plan->snapshot())->map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v)->all();
        $count = 2300;
        $now = now()->toDateTimeString();
        foreach (array_chunk(range(1, $count), 500) as $chunk) {
            DB::table('users')->insert(array_map(fn (int $i) => ['name' => "M{$i}", 'email' => "m{$i}@example.test", 'mobile' => sprintf('+9170%08d', $i), 'password' => 'x', 'account_status' => 'active', 'created_at' => $now, 'updated_at' => $now], $chunk));
            $users = DB::table('users')->where('email', 'like', 'm%@example.test')->orderByDesc('id')->limit(count($chunk))->pluck('id')->reverse()->values();
            DB::table('members')->insert(array_map(fn (int $i, int $k) => ['user_id' => $users[$k], 'full_name' => "M{$i}", 'status' => $i % 10 === 0 ? 'suspended' : 'approved', 'membership_id' => sprintf('BULK-%06d', $i), 'created_at' => $now, 'updated_at' => $now], $chunk, array_keys($chunk)));
            $members = DB::table('members')->whereIn('user_id', $users)->pluck('id');
            DB::table('membership_status_history')->insert($members->map(fn ($id) => ['member_id' => $id, 'to_status' => 'approved', 'changed_at' => '2026-01-10 06:00:00'])->all());
            DB::table('member_memberships')->insert($members->map(fn ($id) => array_replace($snapshot, ['member_id' => $id, 'period_type' => 'initial', 'starts_on' => '2026-01-10', 'expires_on' => '2027-12-31', 'status' => 'active', 'registration_fee' => '0.00', 'created_at' => $now, 'updated_at' => $now]))->all());
        }

        // Too many for a web request: on the queue, once.
        Queue::fake();
        $this->asAdmin($this->officer)->post($this->url())->assertSessionHas('status', __('voters.generation_queued'));
        $this->post($this->url())->assertSessionHas('error', __('voters.errors.already_generating'));
        Queue::assertPushed(GenerateVoterList::class, 1);
        $this->get($this->url())->assertOk()->assertSee(__('voters.running'));
        $this->assertSame(0, VoterListVersion::query()->count());

        DB::enableQueryLog();
        (new GenerateVoterList($this->election->id, $this->officer->id))->handle(app(VoterListService::class));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $version = VoterListVersion::query()->sole();
        $this->assertSame([2071, 230], [$version->eligible_count, $version->excluded_count]);
        $this->assertTrue(VoterListService::isIntact($version));
        $this->assertLessThan(120, $queries, 'Queries grow with the chunks, not with the members.');
        $this->get($this->url())->assertOk()->assertDontSee(__('voters.running'));
        $this->get($this->url("/{$version->id}?show=excluded&reason=suspended"))->assertOk()->assertSee('M10')->assertDontSee('>M11<', false);
    }

    public function test_the_queued_job_checks_again_and_reports_problems(): void
    {
        $this->voter();
        $handle = fn (int $election, int $user) => (new GenerateVoterList($election, $user))->handle(app(VoterListService::class));
        $handle($this->election->id, $this->electionOfficer()->id);
        $handle($this->election->id, 999999);
        $handle(999999, $this->officer->id);
        $this->assertSame(0, VoterListVersion::query()->count());

        $this->decideRules($this->election, ['voter_fee_check' => null]);
        Cache::put(GenerateVoterList::runningKey($this->election->id), true, 60);
        $handle($this->election->id, $this->officer->id);
        $this->assertFalse(Cache::has(GenerateVoterList::runningKey($this->election->id)));
        $this->asAdmin($this->officer)->get($this->url())->assertOk()->assertSee(__('voters.last_problem'));

        $this->decideRules($this->election);
        $handle($this->election->id, $this->officer->id);
        $this->assertSame(1, VoterListVersion::query()->count());
        $this->get($this->url())->assertOk()->assertDontSee(__('voters.last_problem'));

        (new GenerateVoterList($this->election->id, $this->officer->id))->failed(new \RuntimeException('x'));
        $this->get($this->url())->assertOk()->assertSee(__('voters.errors.generation_failed'));
    }

    // ---- What a member sees ---------------------------------------------------------------------

    public function test_members_see_their_own_entry_from_publication_on(): void
    {
        $eligible = $this->voter('Asha');
        $excluded = $this->voter('Bina', [], '2026-12-01');
        $checker = $this->assignedOfficer($this->election, $this->admin);
        $page = function (Member $member) {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($member->user->fresh(), 'web')->get('/member/elections')->assertOk();
        };

        $page($eligible)->assertSee(__('voters.own.not_published'));
        $version = $this->generate($this->election, $this->officer);
        foreach (['draft', 'approved'] as $status) {
            $this->advanceList($version, $status, $this->officer, $checker);
            $page($eligible)->assertSee(__('voters.own.not_published'));
        }
        $this->advanceList($version, 'published', $this->officer, $checker);
        $page($eligible)->assertSee(__('voters.own.eligible'))->assertDontSee('Bina');
        $page($excluded)->assertSee(__('voters.own.excluded', ['reason' => __('voters.reasons.duration_too_short')]))->assertDontSee('Asha');
        $later = $this->voter('Chitra');
        $page($later)->assertSee(__('voters.own.not_listed'));

        $this->advanceList($version, 'frozen', $this->officer, $checker);
        $page($eligible)->assertSee(__('voters.own.eligible_final'));
        $eligible->user->forceFill(['locale' => 'hi'])->save();
        $page($eligible)->assertSee(__('voters.own.eligible_final', [], 'hi'))->assertDontSee('voters.own');

        // Applicants and other elections.
        $applicant = Member::factory()->create(['status' => MembershipStatus::PendingVerification]);
        $page($applicant)->assertDontSee(__('voters.own.title'));
        $second = $this->electionWithRules(['name_en' => 'Second election']);
        $eligible->user->forceFill(['locale' => 'en'])->save();
        $page($eligible)->assertSee('Second election')->assertSee(__('voters.own.not_published'))->assertSee(__('voters.own.eligible_final'));
        $this->assertNotNull($second);
        // There is no public list.
        $this->app['auth']->forgetGuards();
        foreach (['/elections/NEC-2027', '/elections', '/candidates/NEC-2027'] as $public) {
            $this->get($public)->assertDontSee('Asha')->assertDontSee('Bina');
        }
    }

    public function test_screens_in_hindi(): void
    {
        $this->voter();
        $version = $this->generate($this->election, $this->officer);
        $this->officer->forceFill(['locale' => 'hi'])->save();
        foreach (['', "/{$version->id}", "/{$version->id}/compare/{$version->id}"] as $path) {
            $this->asAdmin($this->officer)->get($this->url($path))->assertOk()->assertSee(__('voters.title', [], 'hi'))->assertDontSee('voters.blockers')->assertDontSee('voters.steps')->assertDontSee('elections.rules.');
        }
        $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertSee(route('admin.elections.voters.index', $this->election));
        $this->get("/admin/elections/{$this->election->id}/rules")->assertOk()->assertSee(__('elections.rules.fee_checks.current_period', [], 'hi'));
    }
}
