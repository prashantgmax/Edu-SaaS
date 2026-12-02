<?php

namespace Tests\Feature\Approvals;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalActions;
use App\Services\Approvals\ApprovalContext;
use App\Services\Approvals\ApprovalService;
use App\Services\Approvals\Fingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Tests\Concerns\CreatesAdmins;
use Tests\Support\RenameElectionAction;
use Tests\TestCase;

/**
 * Roadmap Phase 12 (SRS §14): maker cannot approve, unauthorized checker
 * blocked, nothing runs before approval, rejected / stale / expired requests
 * never run, everything audited.
 */
class MakerCheckerTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private RenameElectionAction $action;

    private ApprovalService $service;

    private User $maker;

    private User $checker;

    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->action = new RenameElectionAction;
        app(ApprovalActions::class)->register($this->action);
        $this->service = app(ApprovalService::class);
        $this->maker = $this->superAdmin(['name' => 'Maker Person']);
        $this->checker = $this->superAdmin(['name' => 'Checker Person']);
        $this->election = Election::factory()->create(['name_en' => 'Old name', 'status' => ElectionStatus::FinalCandidatesPublished]);
    }

    private function ask(?User $maker = null, string $name = 'New name'): ApprovalRequest
    {
        return $this->service->submit('voter_list_freeze', $this->election->fresh(), ['name_en' => $name], 'Committee decision 7', $maker ?? $this->maker);
    }

    private function officer(?Election $for = null): User
    {
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($for ?? $this->election, $officer, $this->maker);

        return $officer->fresh();
    }

    private function asAdmin(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->fresh(), 'admin');
    }

    private function assertDenied(string $key, callable $attempt): void
    {
        try {
            $attempt();
            $this->fail("Expected {$key}.");
        } catch (AdminActionDenied $e) {
            $this->assertSame($key, $e->messageKey);
        }
    }

    private function assertNothingRan(): void
    {
        $this->assertSame([], $this->action->executions);
        $this->assertSame('Old name', $this->election->fresh()->name_en);
    }

    // ---- Request, then approval, then action ---------------------------------

    public function test_the_action_runs_only_after_another_person_approves(): void
    {
        $request = $this->ask();

        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->status);
        $this->assertNothingRan();
        $this->assertSame('Committee decision 7', $request->reason);
        $this->assertSame(['name_en' => 'New name'], $request->fresh()->payload['proposed']);
        $this->assertSame('Old name', $request->fresh()->payload['before']['name_en']);
        $this->assertSame($this->election->id, $request->election_id);

        $this->service->approve($request, $this->checker, 'Checked against the minutes');

        $request->refresh();
        $this->assertSame(ApprovalRequest::STATUS_EXECUTED, $request->status);
        $this->assertSame([$this->checker->id, 'Checked against the minutes'], [$request->decided_by_user_id, $request->decision_comment]);
        $this->assertNotNull($request->decided_at);
        $this->assertNotNull($request->executed_at);
        $this->assertSame('New name', $this->election->fresh()->name_en);
        $this->assertSame([['maker' => $this->maker->id, 'checker' => $this->checker->id, 'reason' => 'Committee decision 7']], $this->action->executions);
    }

    public function test_the_maker_cannot_decide_their_own_request(): void
    {
        $request = $this->ask();

        $this->assertDenied('approvals.errors.own_request', fn () => $this->service->approve($request, $this->maker, 'OK'));
        $this->assertDenied('approvals.errors.own_request', fn () => $this->service->reject($request, $this->maker, 'No'));
        $this->asAdmin($this->maker)->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])->assertRedirect()->assertSessionHas('error', __('approvals.errors.own_request'));

        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertNothingRan();
        $this->assertSame(3, AdminActivityLog::query()->where('action', 'approval.self_decision_refused')->count());

        // The database refuses it too, whatever the code does.
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('approval_requests')->where('id', $request->id)->update(['decided_by_user_id' => $this->maker->id]);
    }

    public function test_a_rejected_request_never_runs(): void
    {
        $request = $this->ask();
        $this->service->reject($request, $this->checker, 'Wrong list');

        $this->assertSame(ApprovalRequest::STATUS_REJECTED, $request->fresh()->status);
        $this->assertSame('Wrong list', $request->fresh()->decision_comment);
        $this->assertDenied('approvals.errors.not_pending', fn () => $this->service->approve($request, $this->checker, 'Changed my mind'));
        $this->assertDenied('approvals.errors.not_pending', fn () => $this->service->approve($request, $this->superAdmin(), 'Third person'));
        $this->assertNothingRan();

        // A new request is possible.
        $this->service->approve($this->ask(), $this->checker, 'Now right');
        $this->assertSame('New name', $this->election->fresh()->name_en);
    }

    public function test_an_executed_request_does_not_run_again(): void
    {
        $request = $this->ask();
        $this->service->approve($request, $this->checker, 'OK');
        $this->assertDenied('approvals.errors.not_pending', fn () => $this->service->approve($request, $this->superAdmin(), 'Again'));
        $this->assertDenied('approvals.errors.not_pending', fn () => $this->service->reject($request, $this->superAdmin(), 'Undo'));
        $this->assertCount(1, $this->action->executions);
    }

    public function test_reason_and_comment_are_required(): void
    {
        $this->assertDenied('approvals.errors.reason_required', fn () => $this->service->submit('voter_list_freeze', $this->election, ['name_en' => 'x'], "  \n", $this->maker));
        $request = $this->ask();
        foreach (['approve', 'reject'] as $decision) {
            $this->assertDenied('approvals.errors.comment_required', fn () => $this->service->{$decision}($request, $this->checker, '   '));
            $this->asAdmin($this->checker)->post("/admin/approvals/{$request->id}/{$decision}", ['comment' => ''])->assertSessionHasErrors('comment');
        }
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertNothingRan();
    }

    public function test_an_invalid_change_is_not_even_requested(): void
    {
        $this->assertDenied('approvals.errors.unknown_action', fn () => $this->service->submit('voter_list_freeze', $this->election, ['name_en' => ' '], 'x', $this->maker));
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_one_open_request_per_action_and_record(): void
    {
        $this->ask();
        $this->assertDenied('approvals.errors.already_pending', fn () => $this->ask($this->checker, 'Another name'));

        $other = Election::factory()->create();
        $this->assertNotNull($this->service->submit('voter_list_freeze', $other, ['name_en' => 'Fine'], 'x', $this->maker));
        $this->assertSame(2, ApprovalRequest::query()->count());
    }

    // ---- Authorization -----------------------------------------------------------

    public function test_unauthorized_checkers_are_blocked(): void
    {
        $request = $this->ask();
        $unassigned = $this->electionOfficer();
        $elsewhere = $this->officer(Election::factory()->create());
        $verifier = $this->verificationOfficer();
        $member = $this->member();
        $inactive = $this->superAdmin(['account_status' => User::STATUS_INACTIVE]);

        foreach ([$unassigned, $elsewhere, $verifier, $member, $inactive] as $i => $user) {
            $this->assertDenied('approvals.errors.not_allowed', fn () => $this->service->approve($request, $user, 'OK'));
            $this->assertDenied('approvals.errors.not_allowed', fn () => $this->service->reject($request, $user, 'No'));
        }
        foreach ([$unassigned, $elsewhere, $verifier] as $user) {
            foreach (["/admin/approvals/{$request->id}/approve", "/admin/approvals/{$request->id}/reject"] as $path) {
                $this->asAdmin($user)->post($path, ['comment' => 'OK'])->assertForbidden();
            }
            $this->get("/admin/approvals/{$request->id}")->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($member, 'web')->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])->assertRedirect(route('admin.login'));

        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertNothingRan();
    }

    public function test_a_checker_needs_both_the_check_permission_and_the_actions_permission(): void
    {
        $request = $this->ask();
        $officer = $this->officer();
        $role = Role::query()->where('slug', Role::ELECTION_OFFICER)->sole();

        foreach (['voters.freeze', 'approvals.check'] as $slug) {
            $permission = Permission::query()->where('slug', $slug)->pluck('id');
            $role->permissions()->detach($permission);
            $this->assertDenied('approvals.errors.not_allowed', fn () => $this->service->approve($request, $officer->fresh(), 'OK'));
            $this->asAdmin($officer)->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])->assertForbidden();
            $role->permissions()->attach($permission);
        }
        $this->assertNothingRan();

        // With both, the assigned officer may decide.
        $this->asAdmin($officer)->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])
            ->assertRedirect(route('admin.approvals.show', $request))->assertSessionHas('status', __('approvals.approved'));
        $this->assertSame('New name', $this->election->fresh()->name_en);
    }

    public function test_makers_need_the_permission_and_scope(): void
    {
        foreach ([$this->electionOfficer(), $this->officer(Election::factory()->create()), $this->verificationOfficer(), $this->member(), $this->superAdmin(['account_status' => User::STATUS_INACTIVE])] as $user) {
            $this->assertDenied('approvals.errors.not_allowed', fn () => $this->ask($user));
        }
        $this->assertSame(0, ApprovalRequest::query()->count());
        $this->assertNothingRan();

        $this->assertNotNull($this->ask($this->officer()));
    }

    public function test_a_request_of_somebody_who_lost_the_right_cannot_be_approved(): void
    {
        $officer = $this->officer();
        $request = $this->ask($officer);
        app(AssignmentService::class)->revoke(AdminAssignment::query()->where('user_id', $officer->id)->sole(), $this->maker);

        $this->assertDenied('approvals.errors.maker_not_allowed', fn () => $this->service->approve($request, $this->checker, 'OK'));
        $this->assertNothingRan();
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);

        $this->service->reject($request, $this->checker, 'Officer left');
        $this->assertSame(ApprovalRequest::STATUS_REJECTED, $request->fresh()->status);

        $leaver = $this->superAdmin();
        $second = $this->ask($leaver);
        $leaver->forceFill(['account_status' => User::STATUS_INACTIVE])->save();
        $this->assertDenied('approvals.errors.maker_not_allowed', fn () => $this->service->approve($second, $this->checker, 'OK'));
        $this->assertNothingRan();
    }

    // ---- Stale and expired ----------------------------------------------------------

    public function test_a_request_is_invalid_once_the_record_changed(): void
    {
        foreach ([['name_en' => 'Edited meanwhile'], ['status' => ElectionStatus::VotingOpen], ['voting_starts_at' => '2027-01-01 00:00:00']] as $i => $change) {
            $request = $this->ask();
            $this->election->fresh()->forceFill($change)->save();

            $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('approvals.stale_note'));
            $this->assertDenied('approvals.errors.stale', fn () => $this->service->approve($request, $this->checker, 'OK'));
            $this->assertSame(ApprovalRequest::STATUS_STALE, $request->fresh()->status);
            $this->assertNull($request->fresh()->decided_by_user_id, 'Nobody approved it.');
            $this->assertDenied('approvals.errors.not_pending', fn () => $this->service->approve($request, $this->superAdmin(), 'Again'));
            $this->assertSame($i + 1, AdminActivityLog::query()->where('action', 'approval.stale')->count());
        }
        $this->assertSame([], $this->action->executions);
    }

    public function test_an_unrelated_change_does_not_make_it_stale(): void
    {
        $request = $this->ask();
        $this->election->fresh()->forceFill(['description_en' => 'Not part of the decision'])->save();
        $this->service->approve($request, $this->checker, 'OK');
        $this->assertSame('New name', $this->election->fresh()->name_en);
    }

    public function test_a_request_for_a_deleted_record_is_stale(): void
    {
        $request = $this->ask();
        DB::table('approval_requests')->where('id', $request->id)->update(['election_id' => null]);
        $this->election->delete();

        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('approvals.subject_missing'));
        $this->assertDenied('approvals.errors.stale', fn () => $this->service->approve($request, $this->checker, 'OK'));
        $this->assertSame(ApprovalRequest::STATUS_STALE, $request->fresh()->status);
        $this->assertSame([], $this->action->executions);
    }

    public function test_requests_expire_only_when_a_limit_is_configured(): void
    {
        $this->assertNull(config('approvals.expires_after_hours'));
        $unlimited = $this->ask();
        $this->assertNull($unlimited->expires_at);
        $this->travel(400)->days();
        $this->artisan('eams:approvals:expire')->assertSuccessful();
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $unlimited->fresh()->status);
        $this->service->reject($unlimited, $this->checker, 'Too old');

        config(['approvals.expires_after_hours' => 48]);
        $request = $this->ask();
        $this->travel(49)->hours();

        // Already impossible before the job has run.
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('approvals.overdue_note'));
        $this->assertDenied('approvals.errors.expired', fn () => $this->service->approve($request, $this->checker, 'OK'));
        $this->assertSame(ApprovalRequest::STATUS_EXPIRED, $request->fresh()->status);
        $this->assertNothingRan();

        $second = $this->ask();
        $this->travel(47)->hours();
        $this->assertSame(0, $this->service->expireOverdue());
        $this->travel(2)->hours();
        $this->artisan('eams:approvals:expire')->assertSuccessful();
        $this->assertSame(ApprovalRequest::STATUS_EXPIRED, $second->fresh()->status);
        $this->assertSame(0, $this->service->expireOverdue());
        $this->assertSame(2, AdminActivityLog::query()->where('action', 'approval.expired')->count());
        $this->assertNothingRan();
    }

    public function test_an_overdue_request_does_not_block_a_new_one(): void
    {
        config(['approvals.expires_after_hours' => 1]);
        $old = $this->ask();
        $this->travel(2)->hours();
        $new = $this->ask($this->checker);
        $this->assertSame(ApprovalRequest::STATUS_EXPIRED, $old->fresh()->status);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $new->fresh()->status);
    }

    // ---- Failures and tampering --------------------------------------------------------

    public function test_a_failing_action_changes_nothing_and_stays_open(): void
    {
        $request = $this->ask();
        $this->action->failWith = 'denied';
        $this->assertDenied('approvals.errors.subject_missing', fn () => $this->service->approve($request, $this->checker, 'OK'));
        $this->assertSame('Old name', $this->election->fresh()->name_en);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertNull($request->fresh()->decided_by_user_id);

        $this->action->failWith = 'crash';
        try {
            $this->service->approve($request, $this->checker, 'OK');
            $this->fail('The error must not be hidden.');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertSame('Old name', $this->election->fresh()->name_en);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertSame(['approvals.errors.subject_missing', RuntimeException::class], AdminActivityLog::query()->where('action', 'approval.execution_failed')->orderBy('id')->get()->pluck('new_value.error')->all());
        $this->assertSame(0, AdminActivityLog::query()->whereIn('action', ['approval.approved', 'approval.executed'])->count(), 'Rolled back with everything else.');

        $this->action->failWith = null;
        $this->service->approve($request, $this->checker, 'OK');
        $this->assertSame('New name', $this->election->fresh()->name_en);
    }

    public function test_exactly_the_approved_change_runs_or_nothing(): void
    {
        $request = $this->ask();
        $this->action->normalizeTo = 'Something else';

        $this->assertDenied('approvals.errors.stale', fn () => $this->service->approve($request, $this->checker, 'OK'));
        $this->assertNothingRan();
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
    }

    public function test_what_was_requested_cannot_be_changed_afterwards(): void
    {
        $request = $this->ask();
        foreach ([
            ['payload' => ['before' => [], 'proposed' => ['name_en' => 'Smuggled']]], ['subject_id' => 999], ['reason' => 'Other'], ['action_key' => 'result_publish'],
            ['requested_by_user_id' => $this->checker->id], ['subject_fingerprint' => str_repeat('0', 64)], ['expires_at' => null, 'requested_at' => now()->subYear()],
            ['status' => ApprovalRequest::STATUS_EXECUTED],
            // Hidden behind an allowed status change.
            ['status' => ApprovalRequest::STATUS_APPROVED, 'payload' => ['before' => [], 'proposed' => ['name_en' => 'Smuggled']]],
            ['status' => ApprovalRequest::STATUS_REJECTED, 'requested_by_user_id' => $this->checker->id],
        ] as $change) {
            try {
                $request->fresh()->forceFill($change)->save();
                $this->fail('Must be refused: '.json_encode($change));
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->service->reject($request, $this->checker, 'No');
        foreach ([['status' => ApprovalRequest::STATUS_PENDING], ['status' => ApprovalRequest::STATUS_APPROVED], ['decision_comment' => 'Rewritten'], ['decided_by_user_id' => $this->superAdmin()->id]] as $change) {
            try {
                $request->fresh()->forceFill($change)->save();
                $this->fail('Must be refused: '.json_encode($change));
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(LogicException::class);
        $request->fresh()->delete();
    }

    public function test_the_action_gets_proof_of_the_approval_and_it_cannot_be_forged(): void
    {
        $request = $this->ask();

        // Not approved, wrong people, or a fake approval by the maker.
        foreach ([[$this->maker, $this->checker], [$this->checker, $this->maker], [$this->maker, $this->maker]] as [$maker, $checker]) {
            try {
                ApprovalContext::approved($request, $maker, $checker);
                $this->fail('Not approved.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $unsaved = (new ApprovalRequest)->forceFill(['status' => ApprovalRequest::STATUS_APPROVED, 'requested_by_user_id' => $this->maker->id, 'decided_by_user_id' => $this->checker->id]);
        try {
            ApprovalContext::approved($unsaved, $this->maker, $this->checker);
            $this->fail('Not stored.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        ApprovalContext::withoutSecondPerson('voter_list_freeze', $this->maker, 'x');
    }

    public function test_only_the_service_runs_the_actions(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && ! str_contains($file->getPathname(), 'Approvals'.DIRECTORY_SEPARATOR)) {
                $this->assertDoesNotMatchRegularExpression('/ApprovalContext::(approved|withoutSecondPerson)/', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    // ---- Which actions -------------------------------------------------------------------

    public function test_every_candidate_action_needs_a_second_person_by_default(): void
    {
        // Roadmap Phase 12 list.
        $this->assertSame([
            'election_schedule_publish', 'election_schedule_change', 'election_cancel', 'candidates_final_publish', 'voter_list_approve', 'voter_list_publish',
            'voter_list_freeze', 'voter_list_amend', 'voting_window_change', 'result_approve', 'result_publish', 'tie_resolve',
        ], ApprovalActions::keys());

        foreach (ApprovalActions::keys() as $key) {
            $this->assertTrue(ApprovalActions::requiresSecondPerson($key), $key);
            $this->assertTrue(\App\Support\Rbac\PermissionCatalog::has(ApprovalActions::permission($key)), $key);
            foreach (['en', 'hi'] as $locale) {
                $this->assertNotSame("approvals.actions.{$key}", __("approvals.actions.{$key}", [], $locale));
            }
        }
        $this->assertSame([], config('approvals.switched_off'));
    }

    public function test_undecided_and_unknown_actions_cannot_be_registered(): void
    {
        foreach (['election_cancel', 'election_schedule_change', 'voting_window_change', 'made_up_action'] as $key) {
            try {
                app(ApprovalActions::class)->register(new RenameElectionAction($key));
                $this->fail($key);
            } catch (LogicException) {
                $this->assertFalse(app(ApprovalActions::class)->has($key));
            }
        }

        // And an action without a handler cannot be requested.
        $this->expectException(LogicException::class);
        $this->service->submit('election_cancel', $this->election, ['name_en' => 'x'], 'x', $this->maker);
    }

    public function test_an_action_can_be_switched_off_only_by_its_exact_name(): void
    {
        foreach ([['voter_list'], ['VOTER_LIST_FREEZE'], ['*'], ['true'], [''], ['result_publish']] as $off) {
            config(['approvals.switched_off' => $off]);
            $this->assertTrue(ApprovalActions::requiresSecondPerson('voter_list_freeze'), json_encode($off));
        }

        config(['approvals.switched_off' => ['voter_list_freeze']]);
        $this->assertNull($this->service->submit('voter_list_freeze', $this->election, ['name_en' => 'Direct name'], 'Switched off', $this->maker));
        $this->assertSame('Direct name', $this->election->fresh()->name_en);
        $this->assertSame([['maker' => $this->maker->id, 'checker' => null, 'reason' => 'Switched off']], $this->action->executions);
        $this->assertSame(0, ApprovalRequest::query()->count());
        $this->assertSame('Switched off', AdminActivityLog::query()->where('action', 'approval.not_required')->sole()->reason);

        // Permission and scope still apply.
        $this->assertDenied('approvals.errors.not_allowed', fn () => $this->service->submit('voter_list_freeze', $this->election, ['name_en' => 'x'], 'x', $this->electionOfficer()));
    }

    public function test_switching_off_later_does_not_release_an_open_request(): void
    {
        $request = $this->ask();
        config(['approvals.switched_off' => ['voter_list_freeze']]);
        $this->assertDenied('approvals.errors.own_request', fn () => $this->service->approve($request, $this->maker, 'OK'));
        $this->assertNothingRan();
    }

    // ---- Audit --------------------------------------------------------------------------------

    public function test_every_step_is_audited_also_on_the_elections_own_trail(): void
    {
        $first = $this->ask();
        $this->service->reject($first, $this->checker, 'Not yet');
        $second = $this->ask();
        $this->service->approve($second, $this->checker, 'Fine');

        $expected = [
            ['approval.requested', $this->maker->id, 'Committee decision 7'], ['approval.rejected', $this->checker->id, 'Not yet'],
            ['approval.requested', $this->maker->id, 'Committee decision 7'], ['approval.approved', $this->checker->id, 'Fine'], ['approval.executed', $this->checker->id, null],
        ];
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $rows = $log::query()->where('action', 'like', 'approval.%')->orderBy('id')->get();
            $this->assertSame($expected, $rows->map(fn ($row) => [$row->action, $row->actor_user_id, $row->reason])->all(), $log);
            $this->assertSame([$this->election->id], $rows->pluck('election_id')->unique()->values()->all());
        }
        $executed = AdminActivityLog::query()->where('action', 'approval.executed')->sole();
        $this->assertSame([$second->id, 'voter_list_freeze'], [$executed->subject_id, $executed->new_value['action_key']]);
        $this->assertSame('New name', $executed->new_value['proposed']['name_en']);
    }

    // ---- Screens -------------------------------------------------------------------------------

    public function test_the_queue_shows_only_what_the_administrator_may_see(): void
    {
        $mine = $this->ask();
        $other = Election::factory()->create(['name_en' => 'Second election']);
        $this->service->submit('voter_list_freeze', $other, ['name_en' => 'x'], 'x', $this->maker);

        $this->asAdmin($this->checker)->get('/admin/approvals')->assertOk()->assertSee('Old name')->assertSee('Second election')->assertSee(__('approvals.actions.voter_list_freeze'));
        $this->get('/admin/approvals?status=executed')->assertOk()->assertDontSee('Second election')->assertSee(__('approvals.empty'));
        $this->get('/admin/approvals?status=anything')->assertSessionHasErrors('status');

        $officer = $this->officer();
        $this->asAdmin($officer)->get('/admin/approvals')->assertOk()->assertSee('Old name')->assertDontSee('Second election');
        $this->get("/admin/approvals/{$mine->id}")->assertOk();

        $this->asAdmin($this->electionOfficer())->get('/admin/approvals')->assertOk()->assertDontSee('Old name')->assertSee(__('approvals.empty'));
        $this->asAdmin($this->verificationOfficer())->get('/admin/approvals')->assertForbidden();
    }

    public function test_the_detail_page_shows_the_change_and_the_right_buttons(): void
    {
        $request = $this->ask();
        $this->asAdmin($this->maker)->get("/admin/approvals/{$request->id}")->assertOk()
            ->assertSee('Election '.$this->election->code)->assertSeeInOrder(['Name', 'Old name', 'New name'])->assertSee('Committee decision 7')
            ->assertSee(__('approvals.own_note'))->assertDontSee(route('admin.approvals.approve', $request));

        $this->checker->forceFill(['locale' => 'hi'])->save();
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()
            ->assertSee(__('approvals.approve', [], 'hi'))->assertSee(__('approvals.actions.voter_list_freeze', [], 'hi'))
            ->assertSee(route('admin.approvals.approve', $request))->assertSee('Maker Person')->assertDontSee('approvals.');

        $this->post("/admin/approvals/{$request->id}/reject", ['comment' => 'Nein'])->assertSessionHas('status', __('approvals.rejected', [], 'hi'));
        $this->get("/admin/approvals/{$request->id}")->assertOk()->assertSee('Nein')->assertSee('Checker Person')->assertDontSee(route('admin.approvals.approve', $request));
    }

    public function test_an_action_that_is_not_available_any_more_cannot_be_decided(): void
    {
        $request = $this->ask();
        $this->app->instance(ApprovalActions::class, new ApprovalActions);

        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('approvals.unknown_note'));
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])->assertSessionHas('error', __('approvals.errors.unknown_action'));
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertNothingRan();
    }

    public function test_a_request_whose_record_does_not_fit_its_action_is_invalid(): void
    {
        $request = $this->ask(); // an election, under a key that belongs to voter lists
        $this->app->forgetInstance(ApprovalActions::class);

        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('approvals.stale_note'));
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'OK'])->assertSessionHas('error', __('approvals.errors.stale'));
        $this->assertSame(ApprovalRequest::STATUS_STALE, $request->fresh()->status);
        $this->assertNothingRan();
    }

    public function test_settings_show_the_switches_read_only(): void
    {
        config(['approvals.switched_off' => ['result_publish'], 'approvals.expires_after_hours' => 72]);
        $this->asAdmin($this->checker)->get('/admin/settings')->assertOk()
            ->assertSee(__('approvals.settings.title'))->assertSee(__('approvals.actions.tie_resolve'))
            ->assertSee(__('approvals.settings.off'))->assertSee(__('approvals.settings.unavailable'))->assertSee('72 hours')
            ->assertDontSee('name="result_publish"', false);
    }

    // ---- Fingerprint -----------------------------------------------------------------------------

    public function test_fingerprint_depends_on_values_not_on_order(): void
    {
        $a = ['b' => 1, 'a' => ['y' => null, 'x' => ElectionStatus::Draft], 'list' => [3, 1]];
        $b = ['list' => [3, 1], 'a' => ['x' => 'draft', 'y' => null], 'b' => 1];
        $this->assertSame(Fingerprint::of($a), Fingerprint::of($b));

        foreach ([['b' => 2] + $a, ['b' => '1'] + $a, ['list' => [1, 3]] + $a, ['a' => ['x' => 'draft']] + $a, $a + ['extra' => null]] as $changed) {
            $this->assertNotSame(Fingerprint::of($a), Fingerprint::of($changed), json_encode($changed));
        }

        $utc = new \DateTimeImmutable('2026-12-01 10:00:00', new \DateTimeZone('UTC'));
        $this->assertSame(Fingerprint::of(['t' => $utc]), Fingerprint::of(['t' => $utc->setTimezone(new \DateTimeZone('Asia/Kolkata'))]));
        $this->assertNotSame(Fingerprint::of(['t' => $utc]), Fingerprint::of(['t' => $utc->modify('+1 second')]));

        $this->expectException(\InvalidArgumentException::class);
        Fingerprint::of(['model' => $this->election]);
    }
}
