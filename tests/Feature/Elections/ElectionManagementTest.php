<?php

namespace Tests\Feature\Elections;

use App\Enums\ElectionStatus;
use App\Http\Requests\Admin\ElectionRequest;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\ElectionLevel;
use App\Models\ElectionStatusHistory;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Elections\ElectionService;
use App\Support\Elections\ElectionLocks;
use App\Support\Elections\ElectionSchedule;
use Database\Seeders\ElectionReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 13: create / update, unique code, schedule, locked fields,
 * officer scope, audit (SRS §8.1, §8.2).
 */
class ElectionManagementTest extends TestCase
{
    use BuildsElections, CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->seed(ElectionReferenceSeeder::class);
        $this->admin = $this->superAdmin(['name' => 'Chief Admin']);
    }

    private function officer(Election $election): User
    {
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($election, $officer, $this->admin);

        return $officer->fresh();
    }

    // ---- Create ----------------------------------------------------------------

    public function test_the_form_has_exactly_the_srs_fields(): void
    {
        $html = $this->asAdmin($this->admin)->get('/admin/elections/create')->assertOk()->getContent();
        preg_match_all('/name="([a-z_]+)"/', $html, $names);
        $fields = array_values(array_unique(array_diff($names[1], ['_token', 'locale', 'csrf', 'viewport', 'robots'])));

        // SRS §8.1: name / code, type, description & rules, and the eight dates (texts in both languages).
        $this->assertEqualsCanonicalizing([
            'code', 'election_level_id', 'name_en', 'name_hi', 'description_en', 'description_hi', 'rules_en', 'rules_hi', ...array_keys(ElectionSchedule::FIELDS),
        ], array_values(array_filter($fields, fn (string $f) => ! str_starts_with($f, '_') && $f !== 'csrf-token')));
    }

    public function test_create_stores_a_draft_with_indian_times_in_utc(): void
    {
        $this->asAdmin($this->admin)->post('/admin/elections', $this->electionForm(['code' => 'nec-2027', 'voting_starts_at' => '2027-02-09T01:00']))->assertSessionHasNoErrors()->assertSessionHas('status', __('elections.created'));

        $election = Election::query()->sole();
        $this->assertSame(['NEC-2027', ElectionStatus::Draft, 'national', 'National Election 2027', 'राष्ट्रीय चुनाव 2027'],
            [$election->code, $election->status, $election->geographical_scope, $election->name_en, $election->name_hi]);
        $this->assertSame("Rule 1\nRule 2", $election->rules_en);
        $this->assertSame('2027-02-08 19:30:00', $election->voting_starts_at->format('Y-m-d H:i:s'), '01:00 on the 9th in India.');
        $this->assertSame('2027-01-10 04:30:00', $election->nomination_starts_at->format('Y-m-d H:i:s'));
        $this->assertNull($election->published_at);
        $this->assertSame($this->admin->id, $election->created_by_user_id);

        $this->assertSame(ElectionStatus::Draft, ElectionStatusHistory::query()->sole()->to_status);
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'election.created')->sole();
            $this->assertSame([$election->id, 'NEC-2027'], [$entry->election_id, $entry->new_value['election_code']]);
        }
        $this->get("/admin/elections/{$election->id}")->assertOk()->assertSee('09-02-2027 01:00 AM')->assertSee('National Election 2027');
    }

    public function test_a_draft_may_be_incomplete(): void
    {
        $empty = array_fill_keys(['description_en', 'description_hi', 'rules_en', 'rules_hi', ...array_keys(ElectionSchedule::FIELDS)], '');
        $this->asAdmin($this->admin)->post('/admin/elections', $this->electionForm($empty))->assertSessionHasNoErrors();

        $election = Election::query()->sole();
        $this->assertNull($election->voting_starts_at);
        $this->assertNull($election->rules_hi);
    }

    public function test_the_code_is_unique_has_a_format_and_never_changes(): void
    {
        $this->asAdmin($this->admin)->post('/admin/elections', $this->electionForm());
        foreach (['NEC-2027', 'nec-2027', ' NEC-2027 ', 'AB', '-NEC', 'NEC 2027', 'NEC/2027', 'NEC_2027', '=CMD1', 'चुनाव', str_repeat('A', 41), ''] as $code) {
            $this->post('/admin/elections', $this->electionForm(['code' => $code]))->assertSessionHasErrors('code');
        }
        $this->assertSame(1, Election::query()->count());

        $election = Election::query()->sole();
        $this->put("/admin/elections/{$election->id}", $this->electionForm(['code' => 'OTHER-1', 'name_en' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame(['NEC-2027', 'Renamed'], [$election->fresh()->code, $election->fresh()->name_en]);
    }

    public function test_invalid_values_are_refused(): void
    {
        $inactive = ElectionLevel::query()->create(['code' => 'state', 'name_en' => 'State', 'name_hi' => 'राज्य', 'is_active' => false, 'sort_order' => 9]);
        foreach ([
            ['name_en' => ''], ['name_hi' => ''], ['name_en' => '=1+1'], ['name_en' => str_repeat('x', 201)], ['election_level_id' => ''], ['election_level_id' => $inactive->id], ['election_level_id' => 999],
            ['description_en' => "bad\x07bell"], ['rules_en' => str_repeat('x', 30001)], ['voting_starts_at' => 'tomorrow'], ['voting_starts_at' => '2027-13-01T00:00'], ['result_at' => '1999-01-01T00:00'],
        ] as $bad) {
            $this->asAdmin($this->admin)->post('/admin/elections', $this->electionForm($bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(0, Election::query()->count());
    }

    public function test_schedule_order_is_checked_on_create_and_update(): void
    {
        $this->asAdmin($this->admin);
        foreach ([
            'nomination_ends_at' => '2027-01-10T10:00', 'scrutiny_at' => '2027-01-20T09:59', 'withdrawal_ends_at' => '2027-01-22T09:59', 'final_candidates_at' => '2027-01-25T09:59',
            'voting_starts_at' => '2027-01-27T10:00', 'voting_ends_at' => '2027-02-09T10:00', 'result_at' => '2027-02-11T09:59',
        ] as $field => $tooEarly) {
            $this->post('/admin/elections', $this->electionForm([$field => $tooEarly]))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Election::query()->count());

        $this->post('/admin/elections', $this->electionForm())->assertSessionHasNoErrors();
        $election = Election::query()->sole();
        // Only one date sent: compared with the stored ones.
        $this->put("/admin/elections/{$election->id}", ['voting_ends_at' => '2027-02-01T10:00'])->assertSessionHasErrors('voting_ends_at');
        $this->put("/admin/elections/{$election->id}", ['voting_ends_at' => '2027-02-11T09:30'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-11 04:00:00', $election->fresh()->voting_ends_at->format('Y-m-d H:i:s'));
    }

    public function test_nothing_but_the_form_fields_can_be_set(): void
    {
        $this->asAdmin($this->admin)->post('/admin/elections', $this->electionForm() + [
            'status' => 'result_published', 'geographical_scope' => 'state', 'published_at' => '2020-01-01', 'created_by_user_id' => 999, 'nomination_fee' => '500', 'currency' => 'USD',
        ]);
        $election = Election::query()->sole();
        $this->assertSame([ElectionStatus::Draft, 'national', null, 'INR', null], [$election->status, $election->geographical_scope, $election->published_at, $election->currency, $election->nomination_fee]);
    }

    // ---- Update -------------------------------------------------------------------

    public function test_update_is_audited_with_the_changed_values_only(): void
    {
        $election = $this->draftElection(['code' => 'NEC-2027', 'name_en' => 'Old name', 'name_hi' => 'पुराना']);
        $form = $this->electionForm(['name_en' => 'New name', 'name_hi' => 'पुराना', 'description_en' => 'Test description', 'description_hi' => 'परीक्षण विवरण', 'rules_en' => 'Test rules', 'rules_hi' => 'परीक्षण नियम', 'result_at' => '2027-02-13T10:00']);
        $this->asAdmin($this->admin)->put("/admin/elections/{$election->id}", $form)->assertSessionHas('status', __('elections.updated'));

        $log = AdminActivityLog::query()->where('action', 'election.updated')->sole();
        $this->assertEquals(['name_en' => 'Old name', 'result_at' => '2027-02-12T04:30:00Z'], $log->old_value);
        $this->assertEquals(['name_en' => 'New name', 'result_at' => '2027-02-13T04:30:00Z'], $log->new_value);

        $this->put("/admin/elections/{$election->id}", $form);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'election.updated')->count(), 'No change, no entry.');
    }

    public function test_everything_published_is_locked(): void
    {
        $fields = ['name_en' => 'Changed', 'description_en' => 'Changed', 'rules_hi' => 'बदला', 'nomination_ends_at' => '2027-01-20T10:30', 'voting_starts_at' => '2027-02-09T10:30', 'result_at' => '2027-02-14T10:00'];
        foreach (array_slice(ElectionStatus::cases(), 1) as $status) {
            $election = $this->inStatus($this->draftElection([], withPosts: false), $status);
            $before = $election->getAttributes();

            $this->asAdmin($this->admin)->get("/admin/elections/{$election->id}/edit")->assertRedirect(route('admin.elections.show', $election));
            foreach ($fields as $field => $value) {
                $this->put("/admin/elections/{$election->id}", [$field => $value])->assertSessionHas('error', __('elections.errors.locked'));
            }
            $this->assertSame($before, $election->fresh()->getAttributes(), $status->value);
        }
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'election.updated')->count());
    }

    public function test_numeric_looking_names_are_compared_exactly(): void
    {
        $election = $this->inStatus($this->draftElection(['name_en' => '1000'], withPosts: false), ElectionStatus::Published);
        $this->asAdmin($this->admin)->put("/admin/elections/{$election->id}", ['name_en' => '1e3'])->assertSessionHas('error', __('elections.errors.locked'));
        $this->assertSame('1000', $election->fresh()->name_en);
    }

    public function test_lock_points_can_be_earlier_but_never_later_than_the_roadmap(): void
    {
        $this->assertSame(ElectionStatus::Published, ElectionLocks::lockedFrom(ElectionLocks::POSITIONS));
        config(['elections.locks.positions' => 'nomination_open']);
        $this->assertSame(ElectionStatus::NominationOpen, ElectionLocks::lockedFrom(ElectionLocks::POSITIONS));

        foreach (['voting_open', 'archived', 'draft', 'never', '', null, true] as $value) {
            config(['elections.locks.positions' => $value, 'elections.locks.schedule' => $value]);
            $this->assertSame(ElectionStatus::NominationOpen, ElectionLocks::lockedFrom(ElectionLocks::POSITIONS), json_encode($value));
            $this->assertSame(ElectionStatus::Published, ElectionLocks::lockedFrom(ElectionLocks::SCHEDULE), json_encode($value));
        }
    }

    public function test_the_service_checks_the_lock_itself(): void
    {
        $election = $this->draftElection([], withPosts: false);
        $stale = Election::query()->findOrFail($election->id);
        $this->inStatus($election, ElectionStatus::Published);

        $this->assertSame(ElectionStatus::Draft, $stale->status, 'An old copy in memory.');
        $this->expectExceptionObject(new AdminActionDenied('elections.errors.locked'));
        app(ElectionService::class)->update($stale, ['name_en' => 'Changed'] + $stale->only(['name_hi', 'election_level_id', 'description_en', 'description_hi', 'rules_en', 'rules_hi']) + ElectionSchedule::of($stale), $this->admin);
    }

    // ---- Permission and scope ----------------------------------------------------------

    public function test_only_permitted_administrators_create_and_edit(): void
    {
        $election = $this->draftElection();
        $assigned = $this->officer($election);

        foreach ([$assigned, $this->electionOfficer(), $this->verificationOfficer()] as $user) {
            $this->asAdmin($user)->get('/admin/elections/create')->assertForbidden();
            $this->post('/admin/elections', $this->electionForm())->assertForbidden();
            $this->post("/admin/elections/{$election->id}/publish", ['reason' => 'x'])->assertForbidden();
        }
        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $user) {
            $this->asAdmin($user)->get("/admin/elections/{$election->id}")->assertForbidden();
            $this->get("/admin/elections/{$election->id}/edit")->assertForbidden();
            $this->put("/admin/elections/{$election->id}", ['name_en' => 'Changed'])->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->member(), 'web')->get('/admin/elections/create')->assertRedirect(route('admin.login'));

        // The assigned officer may edit (elections.update), but not publish.
        $this->asAdmin($assigned)->get("/admin/elections/{$election->id}")->assertOk()->assertDontSee(route('admin.elections.publish', $election));
        $this->put("/admin/elections/{$election->id}", ['name_en' => 'Changed by officer'])->assertSessionHasNoErrors();
        $this->assertSame('Changed by officer', $election->fresh()->name_en);
        $this->assertSame(1, Election::query()->count());
    }

    public function test_texts_are_shown_escaped(): void
    {
        $election = $this->draftElection(['description_en' => '<script>alert(1)</script>', 'rules_en' => '<img src=x onerror=alert(2)>']);
        $this->asAdmin($this->admin)->get("/admin/elections/{$election->id}")->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_screens_in_hindi(): void
    {
        $election = $this->draftElection();
        $this->admin->forceFill(['locale' => 'hi'])->save();
        foreach (['/admin/elections', '/admin/elections/create', "/admin/elections/{$election->id}", "/admin/elections/{$election->id}/edit", "/admin/elections/{$election->id}/rules"] as $path) {
            $this->asAdmin($this->admin)->get($path)->assertOk()->assertDontSee('elections.')->assertSee(__('admin.menu.elections', [], 'hi'));
        }
    }

    public function test_code_pattern_matches_the_public_route(): void
    {
        $this->assertSame(1, preg_match(ElectionRequest::CODE_PATTERN, 'NEC-2027'));
        $this->assertStringEndsWith('/elections/NEC-2027', route('elections.show', 'NEC-2027'));
    }
}
