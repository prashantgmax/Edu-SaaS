<?php

namespace Tests\Feature\Voters;

use App\Jobs\ExportVoterList;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\FileUpload;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Services\Voters\VoterListExportService;
use App\Support\Elections\VoterLists;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 16: version history, differences, PDF / Excel export.
 */
class VoterListVersionTest extends TestCase
{
    use BuildsElections, BuildsVoters, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private User $officer;

    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->election = $this->electionWithRules(['code' => 'NEC-2027', 'name_en' => 'National 2027']);
        $this->officer = $this->assignedOfficer($this->election, $this->admin);
    }

    private function url(VoterListVersion $version, string $path = ''): string
    {
        return "/admin/elections/{$this->election->id}/voters/{$version->id}{$path}";
    }

    private function export(VoterListVersion $version, string $format, string $scope = 'all', ?User $as = null): TestResponse
    {
        return $this->asAdmin($as ?? $this->officer)->post($this->url($version, '/export'), ['format' => $format, 'scope' => $scope]);
    }

    private function list(): VoterListVersion
    {
        $this->voter('Asha Verma', ['membership_id' => 'MEM-000001']);
        $this->voter('Bina Rao', ['membership_id' => 'MEM-000002'], '2026-12-01');
        $this->voter('=HYPERLINK("http://evil")', ['membership_id' => 'MEM-000003']);

        return $this->generate($this->election, $this->officer);
    }

    public function test_the_difference_between_two_versions(): void
    {
        $this->voter('Stays');
        $goes = $this->voter('Goes');
        $short = $this->voter('Comes', [], '2026-12-01');
        $one = $this->generate($this->election, $this->officer);
        $this->suspend($goes, '2027-01-25 00:00:00');
        $this->decideRules($this->election, ['voter_min_membership_months' => 0]);
        $this->voter('New member');
        $two = $this->generate($this->election, $this->officer);

        $names = fn ($query): array => $query->orderBy('snapshot_member_name')->pluck('snapshot_member_name')->all();
        $difference = VoterLists::difference($one, $two);
        $this->assertSame([['Comes', 'New member'], ['Goes']], [$names($difference['added']), $names($difference['removed'])]);
        foreach ([[$one, $two], [$two, $one]] as [$a, $b]) {
            $this->asAdmin($this->officer)->get($this->url($a, "/compare/{$b->id}"))->assertOk()
                ->assertSee(__('voters.compare.heading', ['from' => 1, 'to' => 2]))->assertSee('Comes')->assertSee('New member')->assertSee('Goes')->assertDontSee('Stays');
        }
        $this->assertNotNull($short);
    }

    public function test_history_filters_and_search(): void
    {
        $version = $this->list();
        $this->asAdmin($this->officer)->get("/admin/elections/{$this->election->id}/voters")->assertOk()->assertSee($this->url($version))->assertSee(__('voters.statuses.draft'));
        $page = fn (array $query) => $this->get($this->url($version).'?'.http_build_query($query))->assertOk();
        $page(['show' => 'eligible'])->assertSee('Asha Verma')->assertDontSee('Bina Rao');
        $page(['show' => 'excluded'])->assertSee('Bina Rao')->assertDontSee('Asha Verma');
        $page(['reason' => 'duration_too_short'])->assertSee('Bina Rao')->assertDontSee('Asha Verma');
        $page(['q' => 'MEM-000001'])->assertSee('Asha Verma')->assertDontSee('Bina Rao');
        $page(['q' => '%'])->assertDontSee('Asha Verma');
        foreach ([['show' => 'x'], ['reason' => 'x'], ['q' => ['a']]] as $bad) {
            $this->get($this->url($version).'?'.http_build_query($bad))->assertSessionHasErrors();
        }
        // No contact or profile data on the page.
        $member = \App\Models\Member::query()->where('membership_id', 'MEM-000001')->sole();
        $this->get($this->url($version))->assertOk()->assertDontSee($member->user->mobile)->assertDontSee($member->user->email);
    }

    public function test_excel_holds_number_name_and_result_as_text(): void
    {
        $version = $this->list();
        $response = $this->export($version, 'xlsx')->assertOk();
        $this->assertStringContainsString('filename="voter-list-nec-2027-v1-all.xlsx"', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $path = tempnam(sys_get_temp_dir(), 'eams').'.xlsx';
        file_put_contents($path, $response->getContent());
        $sheet = (new Xlsx)->load($path)->getActiveSheet();
        unlink($path);
        $this->assertSame([
            ['Membership number', 'Name', 'Result', 'Reason'], ['MEM-000001', 'Asha Verma', 'Eligible', null], ['MEM-000002', 'Bina Rao', 'Not eligible', 'Membership too short'],
            ['MEM-000003', '\'=HYPERLINK("http://evil")', 'Eligible', null],
        ], array_map(fn (array $row) => array_map(fn ($cell) => $cell === '' ? null : $cell, $row), $sheet->toArray()));
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B4')->getDataType());

        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'voter_list.exported')->sole();
            $this->assertEquals(['version' => 1, 'format' => 'xlsx', 'scope' => 'all', 'rows' => 3], $entry->new_value);
            $this->assertSame([$this->officer->id, $this->election->id], [$entry->actor_user_id, $entry->election_id]);
        }
    }

    public function test_csv_by_scope_and_in_hindi(): void
    {
        $version = $this->list();
        $csv = (string) $this->export($version, 'csv', 'eligible')->assertOk()->getContent();
        $this->assertStringContainsString('Asha Verma', $csv);
        $this->assertStringNotContainsString('Bina Rao', $csv);
        $this->assertStringNotContainsString('Result', $csv, 'The voter list itself is numbers and names.');
        $csv = (string) $this->export($version, 'csv', 'excluded')->getContent();
        $this->assertStringContainsString('Bina Rao', $csv);
        $this->assertStringNotContainsString('Asha Verma', $csv);

        $this->officer->forceFill(['locale' => 'hi'])->save();
        $csv = (string) $this->export($version, 'csv')->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(__('voters.reasons.duration_too_short', [], 'hi'), $csv);
        $member = \App\Models\Member::query()->where('membership_id', 'MEM-000001')->sole();
        $this->assertStringNotContainsString($member->user->mobile, $csv);
    }

    public function test_pdf_is_complete_or_refused(): void
    {
        $version = $this->list();
        $response = $this->export($version, 'pdf', 'eligible')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        config(['elections.voter_list.pdf_max_rows' => 1]);
        $this->export($version, 'pdf')->assertRedirect()->assertSessionHas('error', __('members.export.errors.pdf_too_long'));
        config(['elections.voter_list.pdf_max_rows' => 1000]);
        $this->voter('आशा वर्मा');
        $hindi = $this->generate($this->election, $this->officer);
        $this->export($hindi, 'pdf')->assertSessionHas('error', __('members.export.errors.pdf_hindi'));
        $this->export($hindi, 'xlsx')->assertOk();
        $this->assertSame(2, AdminActivityLog::query()->where('action', 'voter_list.exported')->count());
        foreach ([['format' => 'exe', 'scope' => 'all'], ['format' => 'csv', 'scope' => 'mobile'], []] as $bad) {
            $this->post($this->url($version, '/export'), $bad)->assertSessionHasErrors();
        }
    }

    public function test_large_exports_run_on_the_queue_for_their_owner_only(): void
    {
        config(['elections.voter_list.export_sync_max_rows' => 2]);
        $version = $this->list();
        Queue::fake();
        $this->export($version, 'csv')->assertSessionHas('status', __('members.export.queued'));
        Queue::assertPushed(ExportVoterList::class, fn (ExportVoterList $job) => [$job->versionId, $job->userId, $job->format, $job->scope] === [$version->id, $this->officer->id, 'csv', 'all']);
        $this->assertSame(0, FileUpload::query()->count());

        $service = app(VoterListExportService::class);
        (new ExportVoterList($version->id, $this->officer->id, 'csv', 'all', 'en'))->handle($service);
        $file = FileUpload::query()->sole();
        Storage::disk('private')->assertExists($file->path);
        $this->get($this->url($version))->assertOk()->assertSee($file->uuid);
        $this->get($this->url($version, "/export/{$file->uuid}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->asAdmin($this->admin)->get($this->url($version, "/export/{$file->uuid}"))->assertNotFound();
        $other = $this->generate($this->election, $this->officer);
        $this->asAdmin($this->officer)->get($this->url($other, "/export/{$file->uuid}"))->assertNotFound();

        // Permission and assignment are checked again when the job runs.
        foreach ([$this->electionOfficer()->id, $this->verificationOfficer()->id, 999999] as $user) {
            (new ExportVoterList($version->id, $user, 'csv', 'all', 'en'))->handle($service);
        }
        $this->assertSame(1, FileUpload::query()->count());

        $this->travel(25)->hours();
        $this->artisan('eams:member-files:prune')->assertSuccessful();
        $this->assertSame(0, FileUpload::query()->count());
        Storage::disk('private')->assertMissing($file->path);
    }

    public function test_export_needs_its_permission(): void
    {
        $version = $this->list();
        Role::query()->where('slug', Role::ELECTION_OFFICER)->sole()->permissions()->detach(Permission::query()->where('slug', 'voters.export')->value('id'));
        $this->export($version, 'csv')->assertForbidden();
        $this->get($this->url($version))->assertOk()->assertDontSee($this->url($version, '/export'));
        $this->export($version, 'csv', 'all', $this->admin)->assertOk();
    }
}
