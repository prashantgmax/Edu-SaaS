<?php

namespace Tests\Feature\Voters;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Models\VoterParticipation;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Voters\AmendVoterListAction;
use App\Services\Voters\VoterListService;
use App\Support\Elections\VoterLists;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 16 (SRS §10): after the freeze only an authorized amendment —
 * permission, reason, second person, new version, audit.
 */
class VoterListAmendmentTest extends TestCase
{
    use BuildsElections, BuildsVoters, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private User $second;

    private User $officer;

    private Election $election;

    private VoterListVersion $frozen;

    private Member $asha;

    private Member $bina;

    private Member $chitra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->second = $this->superAdmin();
        $this->election = $this->electionWithRules();
        $this->officer = $this->assignedOfficer($this->election, $this->admin);
        $this->asha = $this->voter('Asha', ['membership_id' => 'MEM-000001']);
        $this->bina = $this->voter('Bina', ['membership_id' => 'MEM-000002']);
        $this->chitra = $this->voter('Chitra', ['membership_id' => 'MEM-000003'], '2026-12-01'); // too short
        $this->frozen = $this->advanceList($this->generate($this->election, $this->officer), 'frozen', $this->admin, $this->second);
    }

    private function url(?VoterListVersion $version = null, string $path = ''): string
    {
        return "/admin/elections/{$this->election->id}/voters/".($version ?? $this->frozen)->id.$path;
    }

    private function ask(array $data, ?User $as = null): TestResponse
    {
        return $this->asAdmin($as ?? $this->admin)->post($this->url(null, '/amend'), $data + ['reason' => 'Committee decision 5']);
    }

    private function submit(array $add, array $remove = []): ApprovalRequest
    {
        return app(ApprovalService::class)->submit(AmendVoterListAction::KEY, $this->frozen->fresh(), ['add' => $add, 'remove' => $remove], 'x', $this->admin);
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

    public function test_an_amendment_makes_a_new_frozen_version_with_reason_and_audit(): void
    {
        $this->asAdmin($this->admin)->get($this->url())->assertOk()->assertSee(__('voters.amend.request'));
        $this->ask(['add' => 'MEM-000003', 'remove' => "MEM-000002\n"])->assertSessionHas('status', __('voters.requested'));
        $request = ApprovalRequest::query()->latest('id')->first();
        $this->assertSame(1, VoterListVersion::query()->count(), 'Nothing happens before the approval.');
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Mine'])->assertSessionHas('error', __('approvals.errors.own_request'));

        // The second person sees whom, and what the rules say.
        $this->asAdmin($this->second)->get("/admin/approvals/{$request->id}")->assertOk()
            ->assertSee('MEM-000003 Chitra — '.__('voters.by_rules', ['result' => __('voters.reasons.duration_too_short')]))
            ->assertSee('MEM-000002 Bina — '.__('voters.by_rules', ['result' => __('voters.eligible')]))->assertSee('Committee decision 5');
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Checked'])->assertSessionHas('status', __('approvals.approved'));

        $new = VoterListVersion::query()->latest('version_number')->first();
        $old = $this->frozen->fresh();
        $this->assertSame([2, 'frozen', $old->id, 'Committee decision 5', 2, 1], [$new->version_number, $new->status, $new->parent_version_id, $new->reason, $new->eligible_count, $new->excluded_count]);
        $this->assertSame([$this->admin->id, $this->second->id, $this->second->id], [$new->generated_by_user_id, $new->approved_by_user_id, $new->frozen_by_user_id]);
        $this->assertEquals($old->rules_snapshot, $new->rules_snapshot);
        $this->assertSame(['Asha' => null, 'Bina' => 'amendment', 'Chitra' => null], $this->entries($new));
        $this->assertTrue(VoterListService::isIntact($new));

        // The old version is kept exactly as it was.
        $this->assertSame('superseded', $old->status);
        $this->assertSame(['Asha' => null, 'Bina' => null, 'Chitra' => 'duration_too_short'], $this->entries($old));
        $this->assertSame([$this->frozen->content_hash, true], [$old->content_hash, VoterListService::isIntact($old)]);
        $this->assertTrue($this->election->fresh()->frozenVoterList()->first()->is($new));

        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'voter_list.amended')->sole();
            $this->assertSame([$this->second->id, $this->election->id, 'Committee decision 5', ['MEM-000003'], ['MEM-000002'], 1, 2],
                [$entry->actor_user_id, $entry->election_id, $entry->reason, $entry->new_value['added'], $entry->new_value['removed'], $entry->old_value['version'], $entry->new_value['version']]);
        }

        // Members see the new list.
        $this->assertSame(['final' => true, 'eligible' => false, 'reason' => 'amendment'], VoterLists::ownStatus($this->bina, [$this->election])[$this->election->id]);
        $this->assertTrue(VoterLists::ownStatus($this->chitra, [$this->election])[$this->election->id]['eligible']);
        $this->asAdmin($this->admin)->get($this->url($new))->assertOk()->assertSee('Committee decision 5')->assertSee(__('voters.reasons.amendment'));
        $this->get($this->url($new, "/compare/{$old->id}"))->assertOk()->assertSee('MEM-000003')->assertSee('MEM-000002')->assertDontSee('MEM-000001');
    }

    public function test_a_member_who_was_not_on_the_list_can_be_added(): void
    {
        $late = $this->voter('Devi', ['membership_id' => 'MEM-000004']);
        app(ApprovalService::class)->approve($this->submit([$late->id]), $this->second, 'OK');
        $new = VoterListVersion::query()->latest('version_number')->first();
        $this->assertSame(['Asha' => null, 'Bina' => null, 'Chitra' => 'duration_too_short', 'Devi' => null], $this->entries($new));
    }

    public function test_amendments_need_the_permission_and_a_reason(): void
    {
        $this->ask(['add' => 'MEM-000003'], $this->officer)->assertForbidden();
        $this->assertDenied('approvals.errors.not_allowed', fn () => app(ApprovalService::class)->submit(AmendVoterListAction::KEY, $this->frozen, ['add' => [$this->chitra->id]], 'x', $this->officer));
        $request = $this->submit([$this->chitra->id]);
        $this->assertDenied('approvals.errors.not_allowed', fn () => app(ApprovalService::class)->approve($request, $this->officer, 'OK'));
        foreach (['', '  ', null] as $reason) {
            $this->ask(['add' => 'MEM-000003', 'reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->assertSame(1, VoterListVersion::query()->count());
    }

    public function test_what_can_be_added_and_removed(): void
    {
        foreach ([
            [[], [], 'nothing_to_amend'], [[$this->asha->id], [], 'add_already_listed'], [[], [$this->chitra->id], 'remove_not_listed'], [[], [999999], 'remove_not_listed'],
            [[$this->chitra->id], [$this->chitra->id], 'amendment_invalid'], [[999999], [], 'add_not_approved'], [range(1, 201), [], 'amendment_invalid'],
        ] as [$add, $remove, $key]) {
            $this->assertDenied('voters.errors.'.$key, fn () => $this->submit($add, $remove));
        }
        foreach ([MembershipStatus::Suspended, MembershipStatus::Expired, MembershipStatus::Rejected, MembershipStatus::PendingVerification] as $status) {
            $this->chitra->forceFill(['status' => $status])->save();
            $this->assertDenied('voters.errors.add_not_approved', fn () => $this->submit([$this->chitra->id]));
        }
        $applicant = Member::factory()->create(['status' => MembershipStatus::Approved, 'membership_id' => null]);
        $this->assertDenied('voters.errors.add_not_approved', fn () => $this->submit([$applicant->id]));

        $this->ask(['add' => 'MEM-000003, MEM-999999 NOPE'])->assertSessionHasErrors(['add' => __('voters.errors.unknown_numbers', ['numbers' => 'MEM-999999, NOPE'])]);
        $this->ask(['add' => ['x']])->assertSessionHasErrors('add');
        $this->ask(['remove' => implode(',', array_map(fn ($i) => "X{$i}", range(1, 201)))])->assertSessionHasErrors('remove');
        $this->ask([])->assertSessionHas('error', __('voters.errors.nothing_to_amend'));
        $this->asAdmin($this->admin)->from($this->url())->followingRedirects()->post($this->url(null, '/amend'), ['add' => ['x' => ['y']], 'reason' => ['z']])->assertOk();
        $this->assertSame(0, ApprovalRequest::query()->where('action_key', AmendVoterListAction::KEY)->count());
    }

    public function test_only_the_frozen_list_and_only_before_voting(): void
    {
        $blockers = fn (): array => array_map(fn (string $key): string => substr($key, strlen('voters.blockers.')), AmendVoterListAction::blockers($this->frozen->fresh()));
        $this->assertSame([], $blockers());
        foreach (ElectionStatus::cases() as $status) {
            $this->inStatus($this->election, $status);
            $this->assertSame($status->reached(ElectionStatus::Published) && ! $status->reached(ElectionStatus::VotingOpen) ? [] : ['election_status'], $blockers(), $status->value);
        }
        $this->inStatus($this->election, ElectionStatus::FinalCandidatesPublished);
        $request = $this->submit([$this->chitra->id]);
        $this->travelTo($this->election->voting_starts_at->subSecond());
        $this->assertSame([], $blockers());
        $this->travelTo($this->election->voting_starts_at);
        $this->assertSame(['voting_started'], $blockers());
        $this->assertDenied('voters.blockers.voting_started', fn () => app(ApprovalService::class)->approve($request, $this->second, 'OK'));
        app(ApprovalService::class)->reject($request, $this->second, 'Too late');
        $this->asAdmin($this->admin)->get($this->url())->assertOk()->assertSee(__('voters.blockers.voting_started'))->assertDontSee(__('voters.amend.request'));

        // Somebody has voted: never.
        $this->travelTo('2027-01-28 06:00:00');
        $contest = $this->election->positions()->first();
        (new VoterParticipation)->forceFill(['election_id' => $this->election->id, 'election_position_id' => $contest->id, 'member_id' => $this->asha->id, 'voter_eligibility_id' => VoterEligibility::query()->where('member_id', $this->asha->id)->sole()->id, 'has_voted' => true, 'voted_at' => now()])->save();
        $this->assertSame(['election_status'], $blockers());

        $draft = $this->generate($this->electionWithRules(), $this->admin);
        $this->assertDenied('voters.blockers.not_frozen', fn () => app(ApprovalService::class)->submit(AmendVoterListAction::KEY, $draft, ['add' => [$this->chitra->id]], 'x', $this->admin));
    }

    public function test_the_approved_amendment_is_carried_out_exactly_or_not_at_all(): void
    {
        // The rules say something else about the member than when it was requested.
        $request = $this->submit([$this->chitra->id]);
        $this->decideRules($this->election, ['voter_min_membership_months' => 0]); // irrelevant: the frozen list's rules count
        $this->statusAt($this->chitra, MembershipStatus::Suspended, '2027-01-01 00:00:00');
        $this->assertDenied('approvals.errors.stale', fn () => app(ApprovalService::class)->approve($request, $this->second, 'OK'));
        app(ApprovalService::class)->reject($request, $this->second, 'No');

        // Not approved any more.
        $late = $this->voter('Devi');
        $request = $this->submit([$late->id]);
        $this->suspend($late, '2027-01-28 07:00:00');
        $this->assertDenied('voters.errors.add_not_approved', fn () => app(ApprovalService::class)->approve($request, $this->second, 'OK'));
        app(ApprovalService::class)->reject($request, $this->second, 'No');

        // A changed list.
        $request = $this->submit([], [$this->bina->id]);
        DB::table('voter_eligibility')->where('member_id', $this->asha->id)->update(['snapshot_member_name' => 'X']);
        $this->assertDenied('voters.errors.changed', fn () => app(ApprovalService::class)->approve($request, $this->second, 'OK'));
        DB::table('voter_eligibility')->where('member_id', $this->asha->id)->update(['snapshot_member_name' => 'Asha']);
        $this->assertSame(1, VoterListVersion::query()->count());

        // Replaced by another amendment meanwhile.
        app(ApprovalService::class)->approve($request, $this->second, 'OK');
        $this->assertDenied('voters.blockers.not_frozen', fn () => $this->submit([$this->bina->id]));
        $this->frozen = VoterListVersion::query()->latest('version_number')->first();
        app(ApprovalService::class)->approve($this->submit([$this->bina->id]), $this->second, 'Back again');
        $third = VoterListVersion::query()->latest('version_number')->first();
        $this->assertSame([3, 2, ['Asha' => null, 'Bina' => null, 'Chitra' => 'duration_too_short']], [$third->version_number, $third->parentVersion()->first()->version_number, $this->entries($third)]);
        $this->assertSame(1, VoterListVersion::query()->where('status', 'frozen')->count());
    }

    public function test_the_check_value_depends_on_the_version_it_comes_from(): void
    {
        app(ApprovalService::class)->approve($this->submit([], [$this->bina->id]), $this->second, 'OK');
        $new = VoterListVersion::query()->latest('version_number')->first();
        $this->assertTrue(VoterListService::isIntact($new));
        DB::table('voter_list_versions')->where('id', $this->frozen->id)->update(['content_hash' => str_repeat('a', 64)]);
        $this->assertFalse(VoterListService::isIntact($new->fresh()), 'An earlier version cannot be exchanged unnoticed.');
    }
}
