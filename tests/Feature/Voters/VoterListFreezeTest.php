<?php

namespace Tests\Feature\Voters;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voters\ApproveVoterListAction;
use App\Services\Voters\FreezeVoterListAction;
use App\Services\Voters\PublishVoterListAction;
use App\Services\Voters\VoterListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 16: approve / publish / freeze with a second person, frozen
 * list immutable, tamper evidence.
 */
class VoterListFreezeTest extends TestCase
{
    use BuildsElections, BuildsVoters, CreatesAdmins, RefreshDatabase;

    private const ACTIONS = ['approve' => ApproveVoterListAction::class, 'publish' => PublishVoterListAction::class, 'freeze' => FreezeVoterListAction::class];

    private User $admin;

    private User $maker;

    private User $checker;

    private Election $election;

    private VoterListVersion $version;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->fresh();
    }

    private function fresh(): void
    {
        $this->election = $this->electionWithRules();
        $this->maker = $this->assignedOfficer($this->election, $this->admin);
        $this->checker = $this->assignedOfficer($this->election, $this->admin);
        $this->voter('Asha');
        $this->version = $this->generate($this->election, $this->maker);
    }

    private function url(string $path = ''): string
    {
        return "/admin/elections/{$this->election->id}/voters/{$this->version->id}{$path}";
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

    private function submit(string $step): ApprovalRequest
    {
        return app(ApprovalService::class)->submit(self::ACTIONS[$step]::KEY, $this->version->fresh(), [], 'x', $this->maker->fresh());
    }

    /**
     * @return list<string>
     */
    private function blockers(string $step): array
    {
        return array_map(fn (string $key): string => substr($key, strlen('voters.blockers.')), self::ACTIONS[$step]::blockers($this->version->fresh()));
    }

    public function test_each_step_takes_effect_only_after_a_second_person_approves(): void
    {
        $this->voter('Bina', [], '2026-12-01');
        $this->version = $this->generate($this->election, $this->maker);
        $expected = ['approve' => 'approved', 'publish' => 'published', 'freeze' => 'frozen'];

        foreach ($expected as $step => $status) {
            $before = $this->version->fresh()->status;
            $this->asAdmin($this->maker)->get($this->url())->assertOk()->assertSee(__("voters.steps.{$step}.request"));
            $this->post($this->url("/{$step}"), ['reason' => ''])->assertSessionHasErrors('reason');
            $this->post($this->url("/{$step}"), ['reason' => 'Committee decision'])->assertSessionHas('status', __('voters.requested'));
            $this->get($this->url())->assertOk()->assertSee(__('voters.pending'));
            $request = ApprovalRequest::query()->latest('id')->first();
            $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Mine'])->assertSessionHas('error', __('approvals.errors.own_request'));
            $this->assertSame($before, $this->version->fresh()->status);

            $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()
                ->assertSee(__('voters.statuses.'.$status))->assertSee($this->version->content_hash)->assertSee(__('voters.reasons.duration_too_short'))
                ->assertSee(__('elections.rules.fee_checks.current_period'))->assertSee('21-01-2027 12:00 AM');
            $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Checked'])->assertSessionHas('status', __('approvals.approved'));

            $version = $this->version->fresh();
            $this->assertSame([$status, $this->checker->id], [$version->status, $version->{"{$status}_by_user_id"}]);
            $this->assertNotNull($version->{"{$status}_at"});
            foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
                $entry = $log::query()->where('action', "voter_list.{$status}")->sole();
                $this->assertSame([$this->checker->id, $this->election->id, 'Committee decision', $before], [$entry->actor_user_id, $entry->election_id, $entry->reason, $entry->old_value['status']]);
            }
        }
        $this->assertTrue($this->election->fresh()->frozenVoterList()->first()->is($this->version));
        $this->assertNotContains('elections.blockers.no_frozen_list', ElectionLifecycle::votingBlockers($this->election->fresh()));
        $this->asAdmin($this->maker)->get($this->url())->assertOk()->assertDontSee(__('voters.steps.freeze.request'))->assertDontSee(__('voters.amend.request'), 'Officers do not amend.');
    }

    public function test_steps_cannot_be_skipped_or_repeated(): void
    {
        foreach (['publish', 'freeze'] as $step) {
            $this->assertDenied('voters.blockers.wrong_status', fn () => $this->submit($step));
        }
        $this->advanceList($this->version, 'approved', $this->maker, $this->checker);
        foreach (['approve', 'freeze'] as $step) {
            $this->assertDenied('voters.blockers.wrong_status', fn () => $this->submit($step));
        }
        $this->advanceList($this->version, 'frozen', $this->maker, $this->checker);
        foreach (['approve', 'publish', 'freeze'] as $step) {
            $this->asAdmin($this->maker)->post($this->url("/{$step}"), ['reason' => 'x'])->assertSessionHas('error', __('voters.blockers.wrong_status'));
        }
        $this->post($this->url('/unfreeze'), ['reason' => 'x'])->assertNotFound();
    }

    public function test_everything_that_stands_in_the_way(): void
    {
        $this->assertSame([], $this->blockers('approve'));

        // The rules changed.
        $this->decideRules($this->election, ['voter_min_membership_months' => 7]);
        $this->assertSame(['rules_changed'], $this->blockers('approve'));
        $this->decideRules($this->election, ['voter_fee_check' => null]);
        $this->assertSame(['rules_changed'], $this->blockers('approve'));
        $this->decideRules($this->election, ['candidates_may_vote' => false]);
        $this->assertSame(['rules_changed'], $this->blockers('approve'));
        $this->decideRules($this->election, ['candidates_may_vote' => null]);
        $this->assertSame([], $this->blockers('approve'));

        // A newer version.
        $old = $this->version;
        $this->version = $this->generate($this->election, $this->maker);
        $newer = $this->version;
        $this->version = $old;
        $this->assertSame(['wrong_status', 'not_latest'], $this->blockers('approve'));
        $this->version = $newer;

        foreach (ElectionStatus::cases() as $status) {
            $this->inStatus($this->election, $status);
            $this->assertSame($status->reached(ElectionStatus::Published) && ! $status->reached(ElectionStatus::VotingOpen) ? [] : ['election_status'], $this->blockers('approve'), $status->value);
        }
    }

    public function test_a_list_without_voters_cannot_be_approved(): void
    {
        $empty = $this->electionWithRules([], ['voter_min_membership_months' => 1200]);
        $this->version = $this->generate($empty, $this->admin);
        $this->assertSame(['empty'], $this->blockers('approve'));
    }

    public function test_no_freeze_after_the_voting_start(): void
    {
        $this->advanceList($this->version, 'published', $this->maker, $this->checker);
        $this->travelTo($this->election->voting_starts_at->subSecond());
        $this->assertSame([], $this->blockers('freeze'));
        $request = $this->submit('freeze');
        $this->travelTo($this->election->voting_starts_at);
        $this->assertSame(['voting_started'], $this->blockers('freeze'));
        $this->assertDenied('voters.blockers.voting_started', fn () => app(ApprovalService::class)->approve($request, $this->checker, 'OK'));
        $this->assertSame('published', $this->version->fresh()->status);
        config(['elections.voter_list.allow_changes_after_voting_start' => true]);
        $this->assertSame([], $this->blockers('freeze'));
    }

    public function test_any_change_after_the_request_makes_it_invalid(): void
    {
        $changes = [
            'member suspended' => function (): void {
                $this->suspend(VoterEligibility::query()->where('voter_list_version_id', $this->version->id)->first()->member()->first(), '2027-01-28 07:00:00');
            },
            'new version' => fn () => $this->generate($this->election, $this->maker),
            'rules' => fn () => $this->decideRules($this->election, ['voter_min_membership_months' => 3]),
            'voting start' => fn () => $this->election->forceFill(['voting_starts_at' => $this->election->voting_starts_at->addHour()])->save(),
        ];
        foreach ($changes as $what => $change) {
            $this->fresh();
            $request = $this->submit('approve');
            $change();
            $this->assertDenied('approvals.errors.stale', fn () => app(ApprovalService::class)->approve($request, $this->checker, 'OK'));
            $this->assertNotSame('approved', $this->version->fresh()->status, $what);
        }
    }

    public function test_members_who_are_no_longer_approved_are_shown_and_not_removed(): void
    {
        $this->voter('Bina');
        $this->version = $this->generate($this->election, $this->maker);
        $this->suspend(VoterEligibility::query()->where('snapshot_member_name', 'Bina')->where('voter_list_version_id', $this->version->id)->sole()->member()->first(), '2027-01-28 07:00:00');

        $this->asAdmin($this->maker)->get($this->url())->assertOk()->assertSee(__('voters.no_longer_approved'));
        $this->get($this->url('?show=flagged'))->assertOk()->assertSee('Bina')->assertDontSee('>Asha<', false);
        $request = $this->submit('approve');
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('voters.no_longer_approved'));
        app(ApprovalService::class)->approve($request, $this->checker, 'OK');
        $this->assertSame(['Asha' => null, 'Bina' => null], $this->entries($this->version));
    }

    public function test_each_step_needs_its_own_permission(): void
    {
        $role = Role::query()->where('slug', Role::ELECTION_OFFICER)->sole();
        foreach (['approve', 'publish', 'freeze'] as $step) {
            $role->permissions()->detach(Permission::query()->where('slug', 'voters.'.$step)->value('id'));
            $this->asAdmin($this->maker)->post($this->url("/{$step}"), ['reason' => 'x'])->assertForbidden();
            $this->get($this->url())->assertOk()->assertDontSee(__("voters.steps.{$step}.request"));
            $this->assertDenied('approvals.errors.not_allowed', fn () => $this->submit($step));
        }
        $role->permissions()->detach(Permission::query()->whereIn('slug', ['voters.generate', 'voters.export'])->pluck('id'));
        $this->asAdmin($this->maker)->get($this->url())->assertForbidden();
    }

    public function test_a_changed_list_is_noticed_at_every_step_and_before_voting(): void
    {
        $tamper = fn () => DB::table('voter_eligibility')->where('voter_list_version_id', $this->version->id)->update(['is_eligible' => DB::raw('not is_eligible')]);
        $tamper();
        $this->assertFalse(VoterListService::isIntact($this->version->fresh()));
        $this->assertDenied('voters.errors.changed', fn () => $this->submit('approve'));
        $tamper();
        $request = $this->submit('approve');

        // Between request and approval, with the visible numbers unchanged.
        DB::table('voter_eligibility')->where('voter_list_version_id', $this->version->id)->update(['snapshot_member_name' => 'Somebody else']);
        $this->assertDenied('voters.errors.changed', fn () => app(ApprovalService::class)->approve($request, $this->checker, 'OK'));
        DB::table('voter_eligibility')->where('voter_list_version_id', $this->version->id)->update(['snapshot_member_name' => 'Asha']);
        app(ApprovalService::class)->approve($request, $this->checker, 'OK');
        $this->advanceList($this->version, 'frozen', $this->maker, $this->checker);
        $this->assertNotContains('elections.blockers.list_changed', ElectionLifecycle::votingBlockers($this->election->fresh()));

        foreach ([
            fn () => DB::table('voter_eligibility')->where('voter_list_version_id', $this->version->id)->delete(),
            fn () => DB::table('voter_eligibility')->insert(['voter_list_version_id' => $this->version->id, 'member_id' => $this->voter('Smuggled')->id, 'is_eligible' => true]),
            fn () => DB::table('voter_list_versions')->where('id', $this->version->id)->update(['rules_snapshot' => '{}']),
            fn () => DB::table('voter_list_versions')->where('id', $this->version->id)->update(['content_hash' => str_repeat('0', 64)]),
            fn () => DB::table('voter_list_versions')->where('id', $this->version->id)->update(['content_hash' => null]),
            fn () => DB::table('voter_list_versions')->where('id', $this->version->id)->update(['eligible_count' => 99]),
        ] as $i => $change) {
            DB::beginTransaction();
            $change();
            $this->assertContains('elections.blockers.list_changed', ElectionLifecycle::votingBlockers($this->election->fresh()), "Change {$i}");
            DB::rollBack();
        }
    }

    public function test_a_frozen_list_cannot_be_edited(): void
    {
        $this->advanceList($this->version, 'frozen', $this->maker, $this->checker);
        $frozen = $this->version->fresh();
        $entry = VoterEligibility::query()->where('voter_list_version_id', $frozen->id)->first();

        foreach ([
            fn () => $entry->forceFill(['is_eligible' => false])->save(), fn () => $entry->delete(), fn () => $frozen->delete(),
            fn () => $frozen->fresh()->forceFill(['eligible_count' => 5])->save(), fn () => $frozen->fresh()->forceFill(['content_hash' => 'x'])->save(),
            fn () => $frozen->fresh()->forceFill(['rules_snapshot' => []])->save(), fn () => $frozen->fresh()->forceFill(['status' => 'draft'])->save(),
            fn () => $frozen->fresh()->forceFill(['status' => 'published'])->save(), fn () => $frozen->fresh()->forceFill(['frozen_by_user_id' => $this->maker->id])->save(),
            fn () => $frozen->fresh()->forceFill(['status' => 'superseded', 'frozen_at' => null])->save(), fn () => $frozen->fresh()->forceFill(['version_number' => 7])->save(),
        ] as $i => $edit) {
            try {
                $edit();
                $this->fail("Edit {$i} must be refused.");
            } catch (LogicException) {
                $this->assertTrue(VoterListService::isIntact($frozen->fresh()), "Edit {$i}");
            }
        }
        $this->assertSame('frozen', $frozen->fresh()->status);
    }

    public function test_drafts_change_only_along_the_steps(): void
    {
        foreach (['published', 'frozen'] as $status) {
            try {
                $this->version->fresh()->forceFill(['status' => $status])->save();
                $this->fail("Draft → {$status}");
            } catch (LogicException) {
                $this->assertSame('draft', $this->version->fresh()->status);
            }
        }
        $replaced = $this->version;
        $this->version = $this->generate($this->election, $this->maker);
        $this->expectException(LogicException::class);
        $replaced->fresh()->forceFill(['status' => 'approved'])->save();
    }
}
