<?php

namespace Tests\Feature\Membership;

use App\Jobs\ExportMembers;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Files\PrivateFileStore;
use App\Services\Membership\MemberExportService;
use App\Support\SpreadsheetSafe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 10: PDF / Excel export, export permission, scope, audit and
 * formula-injection protection.
 */
class MemberExportTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin();
    }

    private function sheet(string $bytes): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'eams').'.xlsx';
        file_put_contents($path, $bytes);
        $sheet = (new Xlsx)->load($path)->getActiveSheet();
        unlink($path);

        return $sheet;
    }

    private function export(User $user, string $format, array $filters = []): string
    {
        return (string) $this->asAdmin($user)->post('/admin/members/exports', ['format' => $format] + $filters)->assertOk()->getContent();
    }

    private function officerWithExport(): User
    {
        $role = Role::query()->where('slug', Role::VERIFICATION_OFFICER)->sole();
        $role->permissions()->syncWithoutDetaching(Permission::query()->where('slug', 'members.export')->pluck('id'));

        return $this->verificationOfficer();
    }

    public function test_excel_export_has_the_listed_columns_as_plain_text(): void
    {
        $member = $this->approvedMember($this->admin, null, ['mobile' => '+919811100001', 'email' => 'asha@example.test']);
        $this->completeDraft($this->applicant(), MembershipPlan::factory()->free()->create()); // private

        $response = $this->asAdmin($this->admin)->post('/admin/members/exports', ['format' => 'xlsx'])->assertOk();
        $this->assertStringContainsString('attachment; filename="members-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $sheet = $this->sheet($response->getContent());
        $rows = $sheet->toArray();
        $this->assertCount(2, $rows, 'Drafts are never exported.');
        $this->assertSame(['Membership number', 'Registration Reference', 'Name', 'Mobile', 'Email', 'Institution', 'Designation', 'Status', 'Valid until'], $rows[0]);
        $this->assertSame([
            $member->membership_id, $member->registration_reference, 'Asha Kumari Verma', '+919811100001', 'asha@example.test',
            'Government Higher Secondary School', 'Test designation', 'Approved',
            $member->memberships()->sole()->expires_on->format('d-m-Y'),
        ], $rows[1]);

        foreach (range('A', 'I') as $column) {
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($column.'2')->getDataType(), $column);
        }
    }

    public function test_formula_injection_is_neutralised_in_every_format(): void
    {
        $member = $this->approvedMember($this->admin);
        $member->forceFill(['full_name' => '=cmd|\'/C calc\'!A0', 'institution_name' => "\t@SUM(1+1)"])->save();

        $sheet = $this->sheet($this->export($this->admin, 'xlsx'));
        $this->assertSame("'=cmd|'/C calc'!A0", $sheet->getCell('C2')->getValue());
        $this->assertSame("'@SUM(1+1)", $sheet->getCell('F2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());

        $csv = $this->export($this->admin, 'csv');
        $this->assertStringContainsString("\"'=cmd|", $csv);
        $this->assertStringNotContainsString('"=cmd', $csv);
    }

    public function test_spreadsheet_safe_text(): void
    {
        foreach (['=1+1', '+1+1', '-1', '@x', "\t=1", "\r=1", ' =1', "\n=1", '＝1', '＋1', '－1', '＠x', '+cmd', '+91 98'] as $value) {
            $this->assertStringStartsWith("'", SpreadsheetSafe::text($value), json_encode($value));
        }
        foreach (['Asha' => 'Asha', 'आशा वर्मा' => 'आशा वर्मा', '+919811100001' => '+919811100001', 'a=b' => 'a=b', "x\x00y" => 'xy', '' => ''] as $value => $expected) {
            $this->assertSame($expected, SpreadsheetSafe::text($value));
        }
        $this->assertSame('', SpreadsheetSafe::text(null));
    }

    public function test_csv_shows_hindi_in_excel(): void
    {
        $member = $this->approvedMember($this->admin);
        $member->forceFill(['full_name' => 'आशा वर्मा'])->save();

        $csv = $this->export($this->admin, 'csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('आशा वर्मा', $csv);

        $this->admin->forceFill(['locale' => 'hi'])->save();
        $hindi = $this->export($this->admin->fresh(), 'csv');
        $this->assertStringContainsString(__('members.export.columns.full_name', [], 'hi'), $hindi);
        $this->assertStringContainsString('परीक्षण पदनाम', $hindi);
    }

    public function test_pdf_export_is_english_only_and_refused_with_hindi_text(): void
    {
        $member = $this->approvedMember($this->admin);

        $response = $this->asAdmin($this->admin)->post('/admin/members/exports', ['format' => 'pdf'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.exported')->count());

        // C-08: never a PDF with missing names.
        $member->forceFill(['full_name' => 'आशा वर्मा'])->save();
        $this->post('/admin/members/exports', ['format' => 'pdf'])->assertRedirect()->assertSessionHas('error', __('members.export.errors.pdf_hindi'));

        $member->forceFill(['full_name' => 'Asha'])->save();
        config(['eams.member_export.pdf_max_rows' => 0]);
        $this->post('/admin/members/exports', ['format' => 'pdf'])->assertSessionHas('error', __('members.export.errors.pdf_too_long'));
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.exported')->count(), 'A refused export is not an export.');
    }

    public function test_export_follows_search_and_status_and_is_audited(): void
    {
        $this->approvedMember($this->admin)->forceFill(['full_name' => 'Approved Person'])->save();
        $this->submittedMember()->forceFill(['full_name' => 'Submitted Person'])->save();

        $csv = $this->export($this->admin, 'csv', ['status' => 'submitted']);
        $this->assertStringContainsString('Submitted Person', $csv);
        $this->assertStringNotContainsString('Approved Person', $csv);

        $csv = $this->export($this->admin, 'csv', ['q' => 'Approved P']);
        $this->assertStringContainsString('Approved Person', $csv);
        $this->assertStringNotContainsString('Submitted Person', $csv);

        $log = AdminActivityLog::query()->where('action', 'members.exported')->orderBy('id')->get();
        $this->assertEquals(['format' => 'csv', 'rows' => 1, 'status_filter' => 'submitted', 'search' => null], $log[0]->new_value);
        $this->assertSame('Approved P', $log[1]->new_value['search']);
        $this->assertSame($this->admin->id, $log[0]->actor_user_id);

        $this->post('/admin/members/exports', ['format' => 'exe'])->assertSessionHasErrors('format');
        $this->post('/admin/members/exports', ['format' => 'csv', 'status' => 'draft'])->assertSessionHasErrors('status');
    }

    public function test_exporting_needs_the_permission(): void
    {
        $member = $this->approvedMember($this->admin);

        foreach ([$this->verificationOfficer(), $this->electionOfficer()] as $user) {
            $this->asAdmin($user)->post('/admin/members/exports', ['format' => 'csv'])->assertForbidden();
            $this->get('/admin/members/exports')->assertForbidden();
        }
        $this->asAdmin($this->verificationOfficer())->get('/admin/members')->assertOk()->assertDontSee(route('admin.members.exports.store'));
        $this->asMember($member)->post('/admin/members/exports', ['format' => 'csv'])->assertRedirect(route('admin.login'));
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'members.exported')->count());
    }

    public function test_an_officer_exports_only_assigned_members(): void
    {
        $mine = $this->submittedMember();
        $mine->forceFill(['full_name' => 'Assigned Person'])->save();
        $this->submittedMember()->forceFill(['full_name' => 'Unassigned Person'])->save();
        $officer = $this->officerWithExport();
        (new AdminAssignment)->forceFill([
            'user_id' => $officer->id, 'assignment_type' => AdminAssignment::TYPE_MEMBER_VERIFICATION,
            'subject_type' => $mine->getMorphClass(), 'subject_id' => $mine->id, 'assigned_by_user_id' => $this->admin->id, 'assigned_at' => now(),
        ])->save();

        $csv = $this->export($officer, 'csv');
        $this->assertStringContainsString('Assigned Person', $csv);
        $this->assertStringNotContainsString('Unassigned Person', $csv);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.exported')->sole()->new_value['rows']);
    }

    public function test_large_exports_are_queued_private_and_only_for_their_owner(): void
    {
        config(['eams.member_export.sync_max_rows' => 1]);
        $this->approvedMember($this->admin);
        $this->approvedMember($this->admin);

        Queue::fake();
        $this->asAdmin($this->admin)->post('/admin/members/exports', ['format' => 'xlsx', 'q' => 'Asha'])
            ->assertRedirect(route('admin.members.exports.index'))->assertSessionHas('status', __('members.export.queued'));
        Queue::assertPushed(ExportMembers::class, 1);
        $this->assertContains(\Illuminate\Contracts\Queue\ShouldBeEncrypted::class, class_implements(ExportMembers::class));
        $this->assertSame(0, FileUpload::query()->where('purpose', MemberExportService::PURPOSE)->count());

        (new ExportMembers($this->admin->id, 'xlsx', ['q' => 'Asha', 'status' => null], 'en'))->handle(app(MemberExportService::class));
        $file = FileUpload::query()->where('purpose', MemberExportService::PURPOSE)->sole();
        $this->assertSame(PrivateFileStore::DISK, $file->disk);
        Storage::disk('private')->assertExists($file->path);

        $this->get('/admin/members/exports')->assertOk()->assertSee($file->original_name);
        $response = $this->get("/admin/members/exports/{$file->uuid}")->assertOk();
        $this->assertCount(3, $this->sheet($response->streamedContent())->toArray());

        // Not even another Super Admin downloads it.
        $other = $this->superAdmin();
        $this->asAdmin($other)->get("/admin/members/exports/{$file->uuid}")->assertNotFound();
        $this->get('/admin/members/exports')->assertOk()->assertDontSee($file->original_name);

        $this->travel(25)->hours();
        $this->artisan('eams:member-files:prune')->assertSuccessful();
        Storage::disk('private')->assertMissing($file->path);
        $this->assertSame(0, FileUpload::withTrashed()->whereKey($file->id)->count());
    }

    public function test_the_job_checks_the_permission_again(): void
    {
        $this->approvedMember($this->admin);
        $officer = $this->officerWithExport();
        Role::query()->where('slug', Role::VERIFICATION_OFFICER)->sole()->permissions()->detach(Permission::query()->where('slug', 'members.export')->pluck('id'));

        (new ExportMembers($officer->id, 'xlsx', [], 'en'))->handle(app(MemberExportService::class));
        $this->assertSame(0, FileUpload::query()->where('purpose', MemberExportService::PURPOSE)->count());
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'members.exported')->count());
    }

    public function test_a_deactivated_administrator_gets_no_queued_export(): void
    {
        $this->approvedMember($this->admin);
        $leaver = $this->superAdmin();
        $leaver->forceFill(['account_status' => User::STATUS_INACTIVE])->save();

        (new ExportMembers($leaver->id, 'xlsx', [], 'en'))->handle(app(MemberExportService::class));
        $this->assertSame(0, FileUpload::query()->where('purpose', MemberExportService::PURPOSE)->count());
    }

    public function test_no_export_contains_documents_or_extra_personal_data(): void
    {
        $member = $this->approvedMember($this->admin);
        $csv = $this->export($this->admin, 'csv');

        foreach (['1985', 'Ramesh', 'House 12', '462001', (string) $member->currentDocument('identity_proof')->fileUpload->uuid] as $private) {
            $this->assertStringNotContainsString($private, $csv);
        }
        $this->assertInstanceOf(Member::class, $member);
    }
}
