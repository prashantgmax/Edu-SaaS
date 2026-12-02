<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Enums\OtpPurpose;
use App\Jobs\ImportMembers;
use App\Models\AdminActivityLog;
use App\Models\CommunicationConsent;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Membership\MemberImporter;
use App\Services\Membership\MemberImportFailed;
use App\Services\Membership\VerificationService;
use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;
use ZipArchive;

/**
 * Roadmap Phase 10: Excel import — valid, invalid and duplicate rows, dry
 * run, all or nothing, hostile files, permission.
 */
class MemberImportTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Sunita Sharma', 'father_or_husband_name' => 'Mohan Sharma', 'date_of_birth' => '1980-02-29',
            'gender' => 'test_gender', 'mobile' => '9811100001', 'email' => 'sunita@example.test', 'address' => "12 School Road\nTest City", 'pin_code' => '462001',
            'education_qualification' => 'test_qualification', 'profession' => 'test_profession', 'institution_name' => 'Public School', 'designation' => 'test_designation',
            'designation_other' => '', 'experience_years' => '10', 'plan_code' => '',
        ], $overrides);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>|null  $columns
     */
    private function file(array $rows, ?array $columns = null, ?callable $change = null): UploadedFile
    {
        $columns ??= MemberImporter::COLUMNS;
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($columns as $c => $column) {
            $sheet->setCellValue([$c + 1, 1], $column);
        }
        foreach (array_values($rows) as $r => $row) {
            foreach ($columns as $c => $column) {
                $value = $row[$column] ?? null;
                if ($value !== null && $value !== '') {
                    is_string($value)
                        ? $sheet->setCellValueExplicit([$c + 1, $r + 2], $value, DataType::TYPE_STRING)
                        : $sheet->setCellValue([$c + 1, $r + 2], $value);
                }
            }
        }
        if ($change !== null) {
            $change($sheet);
        }
        $path = tempnam(sys_get_temp_dir(), 'eams').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'members.xlsx', null, null, true);
    }

    private function upload(UploadedFile $file, ?User $by = null): ?FileUpload
    {
        $this->asAdmin($by ?? $this->admin)->post('/admin/members/import', ['file' => $file])->assertRedirect()->assertSessionHasNoErrors();

        return FileUpload::query()->where('purpose', MemberImporter::PURPOSE)->latest('id')->first();
    }

    private function assertNothingImported(): void
    {
        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, User::query()->whereNull('role_id')->count());
    }

    // ---- Valid file ------------------------------------------------------------

    public function test_valid_file_is_checked_then_imported_after_confirmation(): void
    {
        $plan = MembershipPlan::factory()->create(['code' => 'annual']);
        $upload = $this->upload($this->file([
            $this->row(['plan_code' => 'annual']),
            // Numbers and dates as Excel really stores them.
            $this->row(['full_name' => 'रवि कुमार', 'mobile' => 9822200002, 'email' => 'RAVI@Example.test', 'date_of_birth' => ExcelDate::stringToExcel('1975-12-31'),
                'pin_code' => 110001, 'experience_years' => 0, 'designation' => 'other', 'designation_other' => 'Librarian']),
        ]));
        $this->assertNotNull($upload);
        Storage::disk('private')->assertExists($upload->path);

        // The check changes nothing.
        $this->get("/admin/members/import/{$upload->uuid}")->assertOk()->assertSee(__('members.import.clean'))->assertSee(__('members.import.rows', ['count' => 2]));
        $this->assertNothingImported();

        $this->post("/admin/members/import/{$upload->uuid}/confirm")->assertRedirect(route('admin.members.import.create'))->assertSessionHas('status', __('members.import.started'));

        $this->assertSame(2, Member::query()->count());
        $sunita = Member::query()->where('full_name', 'Sunita Sharma')->sole();
        $this->assertSame(MembershipStatus::PendingVerification, $sunita->status);
        $this->assertNull($sunita->membership_id);
        $this->assertNotNull($sunita->registration_reference);
        $this->assertSame($plan->id, $sunita->membership_plan_id);
        $this->assertSame('1980-02-29', $sunita->date_of_birth->format('Y-m-d'));
        $this->assertSame("12 School Road\nTest City", $sunita->address->address);
        $this->assertSame('+919811100001', $sunita->user->mobile);
        $this->assertNull($sunita->user->role_id);
        $this->assertNull($sunita->user->mobile_verified_at);
        $this->assertNull($sunita->user->email_verified_at);

        $ravi = Member::query()->where('full_name', 'रवि कुमार')->sole();
        $this->assertSame('+919822200002', $ravi->user->mobile);
        $this->assertSame('ravi@example.test', $ravi->user->email);
        $this->assertSame('1975-12-31', $ravi->date_of_birth->format('Y-m-d'));
        $this->assertSame('110001', $ravi->address->pin_code);
        $this->assertSame(0, $ravi->experience_years);
        $this->assertSame('Librarian', $ravi->designation_other);

        $history = MembershipStatusHistory::query()->where('member_id', $sunita->id)->sole();
        $this->assertNull($history->from_status);
        $this->assertSame(MembershipStatus::PendingVerification, $history->to_status);
        $this->assertSame($this->admin->id, $history->changed_by_user_id);

        $log = AdminActivityLog::query()->where('action', 'members.imported')->sole();
        $this->assertSame(2, $log->new_value['imported']);
        $this->assertSame($upload->sha256, $log->new_value['sha256']);

        // BD-08 (interim): no messages, no consent, no copy of the file left.
        Notification::assertNothingSent();
        $this->assertSame(0, CommunicationConsent::query()->count());
        Storage::disk('private')->assertMissing($upload->path);
        $this->assertSame(0, FileUpload::withTrashed()->whereKey($upload->id)->count());

        $this->get('/admin/members/import')->assertOk()->assertSee(__('members.import.log_done', ['count' => 2]));
        $this->get('/admin/members')->assertOk()->assertSee('Sunita Sharma');
    }

    public function test_imported_members_cannot_be_approved_and_sign_in_only_after_resetting_the_password(): void
    {
        $upload = $this->upload($this->file([$this->row()]));
        $this->post("/admin/members/import/{$upload->uuid}/confirm");
        $member = Member::query()->sole();

        // SRS §4.2: no documents, no plan → not approvable.
        $this->assertNotSame([], app(VerificationService::class)->approvalBlockers($member));
        $this->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error');
        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);
        $this->get("/admin/members/{$member->id}")->assertOk()->assertSee('Sunita Sharma');
        $this->get("/admin/verification/{$member->id}")->assertOk();

        $this->app['auth']->forgetGuards();
        $this->post('/logout');
        $this->post('/forgot-password', ['identifier' => 'sunita@example.test'])->assertRedirect(route('password.reset'));
        $this->post('/reset-password', ['code' => FakeOtpChannel::lastCode(OtpPurpose::PasswordReset), 'password' => 'Teacher2026pass', 'password_confirmation' => 'Teacher2026pass'])
            ->assertRedirect(route('login'));
        $this->post('/login', ['identifier' => 'sunita@example.test', 'password' => 'Teacher2026pass']);
        $this->assertAuthenticatedAs($member->user, 'web');
        $this->get('/member/application')->assertOk()->assertSee(MembershipStatus::PendingVerification->label());
        $this->get('/member/renewal')->assertRedirect(route('member.application.show'));
        $this->get('/member/card')->assertRedirect();
    }

    public function test_blank_rows_are_skipped_and_row_numbers_match_excel(): void
    {
        $upload = $this->upload($this->file([$this->row(), [], $this->row(['mobile' => '123', 'email' => 'b@example.test'])]));
        $this->get("/admin/members/import/{$upload->uuid}")->assertOk()
            ->assertSee(__('members.import.rows', ['count' => 2]))
            ->assertSee(__('members.import.errors.row', ['line' => 4, 'message' => __('members.import.errors.mobile')]));
    }

    // ---- Invalid rows -------------------------------------------------------------

    public function test_every_kind_of_bad_value_is_reported_and_blocks_the_import(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // many uploads in one test
        MembershipPlan::factory()->create(['code' => 'old_plan', 'is_active' => false]);
        \App\Models\MasterOption::factory()->create(['type' => 'profession', 'code' => 'inactive', 'is_active' => false]);

        $bad = [
            ['full_name' => ''], ['full_name' => '=HYPERLINK("http://x")'], ['father_or_husband_name' => 'R2D2 <script>'], ['date_of_birth' => '31/12/1980'],
            ['date_of_birth' => now()->addYear()->format('Y-m-d')], ['date_of_birth' => '1850-01-01'], ['date_of_birth' => ''], ['date_of_birth' => '1981-02-29'],
            ['gender' => 'Test gender'], ['gender' => ''], ['mobile' => ''], ['mobile' => '12345'], ['email' => ''], ['email' => 'not-an-email'],
            ['address' => ''], ['address' => '=1+1'], ['pin_code' => '12345'], ['pin_code' => '012345'], ['education_qualification' => 'unknown'],
            ['profession' => 'inactive'], ['profession' => 'test_gender'], ['institution_name' => ''], ['institution_name' => '@SUM(1)'], ['designation' => 'nope'],
            ['designation' => 'other', 'designation_other' => ''], ['designation_other' => '+cmd'], ['experience_years' => '-1'], ['experience_years' => '2.5'],
            ['experience_years' => '999'], ['experience_years' => ''], ['plan_code' => 'old_plan'], ['plan_code' => 'missing'],
        ];
        foreach ($bad as $change) {
            $upload = $this->upload($this->file([$this->row(), $this->row(['mobile' => '9822200002', 'email' => 'x@example.test']), $this->row(array_replace(['mobile' => '9833300003', 'email' => 'y@example.test'], $change))]));
            $preview = app(MemberImporter::class)->check($upload);
            $this->assertGreaterThan(0, $preview->errorCount, json_encode($change));
            $this->assertSame(3, $preview->total);
            $this->assertCount(2, $preview->rows, json_encode($change));
            foreach ($preview->errors as $message) {
                $this->assertStringContainsString('Row 4:', $message);
            }
        }

        // One bad row: nothing at all is imported.
        $this->get("/admin/members/import/{$upload->uuid}")->assertOk()->assertDontSee(route('admin.members.import.confirm', $upload->uuid));
        $this->post("/admin/members/import/{$upload->uuid}/confirm");
        $this->assertNothingImported();
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.import_refused')->count());
        Storage::disk('private')->assertMissing($upload->path);
    }

    public function test_formulas_are_never_calculated(): void
    {
        $upload = $this->upload($this->file([$this->row()], null, function ($sheet): void {
            $sheet->setCellValue('A2', '=CONCATENATE("Sunita"," Sharma")');
            $sheet->setCellValue('N2', '=5+5');
        }));
        $preview = app(MemberImporter::class)->check($upload);
        $this->assertSame([], $preview->rows);
        $this->assertSame(2, $preview->errorCount);
    }

    public function test_errors_are_capped_for_display_but_counted(): void
    {
        $rows = [];
        for ($i = 0; $i < 130; $i++) {
            $rows[] = $this->row(['mobile' => '98000'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'email' => "m{$i}@example.test", 'gender' => 'bad']);
        }
        $preview = app(MemberImporter::class)->check($this->upload($this->file($rows)));
        $this->assertSame(130, $preview->errorCount);
        $this->assertCount(100, $preview->errors);
    }

    // ---- Duplicates --------------------------------------------------------------

    public function test_duplicates_in_the_file_and_with_existing_accounts_are_refused(): void
    {
        $this->applicant(['mobile' => '+919844400004', 'email' => 'taken@example.test']);

        $cases = [
            [['mobile' => '+91 98111 00001', 'email' => 'other@example.test'], 'duplicate_in_file', 'mobile'],
            [['mobile' => '9822200002', 'email' => 'SUNITA@example.test'], 'duplicate_in_file', 'email'],
            [['mobile' => '09844400004', 'email' => 'other@example.test'], 'duplicate_existing', 'mobile'],
            [['mobile' => '9822200002', 'email' => 'Taken@Example.test'], 'duplicate_existing', 'email'],
        ];
        foreach ($cases as [$change, $error, $field]) {
            $preview = app(MemberImporter::class)->check($this->upload($this->file([$this->row(), $this->row($change)])));
            $this->assertSame([__('members.import.errors.row', ['line' => 3, 'message' => __('members.import.errors.'.$error, ['field' => __('membership.fields.'.$field), 'line' => 2])])], $preview->errors);
        }
    }

    public function test_an_administrators_own_mobile_or_email_is_a_duplicate_too(): void
    {
        $preview = app(MemberImporter::class)->check($this->upload($this->file([$this->row(['mobile' => $this->admin->mobile, 'email' => $this->admin->email])])));
        $this->assertSame(2, $preview->errorCount);
        $this->assertSame($this->admin->role_id, $this->admin->fresh()->role_id);
    }

    public function test_an_account_created_after_the_check_stops_the_whole_import(): void
    {
        $upload = $this->upload($this->file([$this->row(), $this->row(['mobile' => '9822200002', 'email' => 'second@example.test'])]));
        $this->get("/admin/members/import/{$upload->uuid}")->assertOk()->assertSee(__('members.import.clean'));

        $registered = $this->applicant(['email' => 'second@example.test']);
        $this->post("/admin/members/import/{$upload->uuid}/confirm");

        $this->assertSame(0, Member::query()->count());
        $this->assertSame([$registered->id], User::query()->whereNull('role_id')->pluck('id')->all());
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.import_refused')->count());
    }

    public function test_an_account_created_during_the_import_rolls_everything_back(): void
    {
        $upload = $this->upload($this->file([$this->row(), $this->row(['mobile' => '9822200002', 'email' => 'second@example.test'])]));

        // Between the re-check and the second row, somebody registers with that mobile.
        $done = false;
        Event::listen('eloquent.created: '.Member::class, function () use (&$done): void {
            if (! $done) {
                $done = true;
                DB::table('users')->insert(['name' => 'Racer', 'email' => 'racer@example.test', 'mobile' => '+919822200002', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        try {
            app(MemberImporter::class)->import($upload, $this->admin);
            $this->fail('Must be refused.');
        } catch (MemberImportFailed $e) {
            $this->assertSame(__('members.import.errors.changed'), $e->getMessage());
        }
        $this->assertTrue($done);
        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'members.imported')->count());
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.import_refused')->count());
        Storage::disk('private')->assertMissing($upload->path);
    }

    public function test_confirming_twice_imports_once(): void
    {
        $upload = $this->upload($this->file([$this->row()]));
        $this->assertTrue(app(MemberImporter::class)->confirm($upload));
        $this->assertFalse(app(MemberImporter::class)->confirm($upload));
        $job = new ImportMembers($upload->id, $this->admin->id);
        $job->handle(app(MemberImporter::class));
        $job->handle(app(MemberImporter::class));
        $this->post("/admin/members/import/{$upload->uuid}/confirm")->assertNotFound();

        $this->assertSame(1, Member::query()->count());
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'members.imported')->count());
    }

    // ---- Unusable or hostile files -----------------------------------------------

    public function test_files_that_are_not_usable_excel_files_are_refused(): void
    {
        $text = UploadedFile::fake()->createWithContent('members.xlsx', 'full_name,mobile');
        $zipPath = tempnam(sys_get_temp_dir(), 'eams').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('hello.txt', 'not a workbook');
        $zip->close();

        foreach ([$text, new UploadedFile($zipPath, 'members.xlsx', null, null, true)] as $file) {
            $this->asAdmin($this->admin)->post('/admin/members/import', ['file' => $file])->assertSessionHas('error', __('members.import.errors.not_excel'));
        }
        foreach (['members.xls', 'members.csv', 'members.xlsm', 'members.php'] as $name) {
            $this->post('/admin/members/import', ['file' => UploadedFile::fake()->createWithContent($name, 'x')])->assertSessionHasErrors('file');
        }
        $this->post('/admin/members/import', [])->assertSessionHasErrors('file');
        $this->assertSame(0, FileUpload::query()->count());
    }

    public function test_wrong_columns_empty_and_oversized_files_are_refused_and_deleted(): void
    {
        config(['eams.member_import.max_rows' => 2]);
        $columnsError = __('members.import.errors.columns', ['columns' => implode(', ', MemberImporter::COLUMNS)]);
        $many = array_map(fn (int $i) => $this->row(['mobile' => '982220000'.$i, 'email' => "m{$i}@example.test"]), [1, 2, 3]);

        $cases = [
            [$this->file([$this->row()], array_slice(MemberImporter::COLUMNS, 1)), $columnsError],
            [$this->file([$this->row()], [...MemberImporter::COLUMNS, 'aadhaar_number']), $columnsError],
            [$this->file([$this->row()], [...MemberImporter::COLUMNS, 'mobile']), $columnsError],
            [$this->file([$this->row()], null, fn ($sheet) => $sheet->setCellValue('AB1', 'hidden')), $columnsError],
            [$this->file([]), __('members.import.errors.empty')],
            [$this->file($many), __('members.import.errors.too_many_rows', ['max' => 2])],
            [$this->file([$this->row()], null, fn ($sheet) => $sheet->setCellValue('A900000', 'far away')), __('members.import.errors.too_many_rows', ['max' => 2])],
        ];
        foreach ($cases as $i => [$file, $message]) {
            $upload = $this->upload($file);
            $this->assertNotNull($upload, "case {$i}");
            $this->get("/admin/members/import/{$upload->uuid}")->assertRedirect(route('admin.members.import.create'))->assertSessionHas('error', $message);
            Storage::disk('private')->assertMissing($upload->path);
            $this->assertSame(0, FileUpload::query()->count(), "case {$i}");
        }
        $this->assertNothingImported();
    }

    public function test_a_file_that_unpacks_too_large_is_refused_before_it_is_parsed(): void
    {
        config(['eams.member_import.max_unpacked_mb' => 1]);
        $file = $this->file([$this->row()]);
        $zip = new ZipArchive;
        $zip->open($file->getRealPath());
        $zip->addFromString('xl/padding.xml', str_repeat('A', 2 * 1048576));
        $zip->close();
        clearstatcache();
        $this->assertLessThan(100 * 1024, filesize($file->getRealPath()), 'Small on disk, large unpacked.');

        $this->asAdmin($this->admin)->post('/admin/members/import', ['file' => new UploadedFile($file->getRealPath(), 'members.xlsx', null, null, true)])
            ->assertSessionHas('error', __('members.import.errors.too_large'));
        $this->assertSame(0, FileUpload::query()->count());
    }

    public function test_external_entities_are_not_loaded(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'eams');
        file_put_contents($secret, 'TOP-SECRET-CONTENT');

        $file = $this->file([$this->row()]);
        $zip = new ZipArchive;
        $zip->open($file->getRealPath());
        $xml = (string) $zip->getFromName('xl/sharedStrings.xml');
        $xml = (string) preg_replace('/(<\?xml[^>]*\?>)/', '$1<!DOCTYPE sst [<!ENTITY x SYSTEM "file:///'.str_replace('\\', '/', $secret).'">]>', $xml, 1);
        $zip->addFromString('xl/sharedStrings.xml', str_replace('Sunita Sharma', '&x;', $xml));
        $zip->close();

        $upload = $this->upload(new UploadedFile($file->getRealPath(), 'members.xlsx', null, null, true));
        $this->get("/admin/members/import/{$upload->uuid}")->assertDontSee('TOP-SECRET-CONTENT')->assertSessionHas('error', __('members.import.errors.not_excel'));
        $this->assertNothingImported();
    }

    // ---- Permission and privacy ------------------------------------------------------

    public function test_importing_needs_the_permission(): void
    {
        $member = $this->approvedMember($this->admin);
        foreach ([$this->verificationOfficer(), $this->electionOfficer()] as $user) {
            foreach (['/admin/members/import', '/admin/members/import/template'] as $path) {
                $this->asAdmin($user)->get($path)->assertForbidden();
            }
            $this->post('/admin/members/import', ['file' => $this->file([$this->row()])])->assertForbidden();
        }
        $this->asMember($member)->get('/admin/members/import')->assertRedirect(route('admin.login'));
        $this->assertSame(0, FileUpload::query()->where('purpose', MemberImporter::PURPOSE)->count());
    }

    public function test_only_the_uploader_sees_and_confirms_the_file(): void
    {
        $upload = $this->upload($this->file([$this->row()]));
        $other = $this->superAdmin();

        $this->asAdmin($other)->get("/admin/members/import/{$upload->uuid}")->assertNotFound();
        $this->post("/admin/members/import/{$upload->uuid}/confirm")->assertNotFound();
        $this->delete("/admin/members/import/{$upload->uuid}")->assertNotFound();
        Storage::disk('private')->assertExists($upload->path);

        $this->asAdmin($this->admin)->delete("/admin/members/import/{$upload->uuid}")->assertSessionHas('status', __('members.import.discarded'));
        Storage::disk('private')->assertMissing($upload->path);
        $this->assertNothingImported();
    }

    public function test_the_job_checks_the_permission_again_and_deletes_the_file(): void
    {
        $role = Role::query()->where('slug', Role::VERIFICATION_OFFICER)->sole();
        $permission = Permission::query()->where('slug', 'members.import')->pluck('id');
        $role->permissions()->syncWithoutDetaching($permission);
        $officer = $this->verificationOfficer();
        $upload = $this->upload($this->file([$this->row()]), $officer);

        app(MemberImporter::class)->confirm($upload);
        $role->permissions()->detach($permission);
        (new ImportMembers($upload->id, $officer->id))->handle(app(MemberImporter::class));
        $this->assertNothingImported();
        Storage::disk('private')->assertMissing($upload->path);
    }

    public function test_a_deactivated_administrators_confirmed_import_does_not_run(): void
    {
        $leaver = $this->superAdmin();
        $upload = $this->upload($this->file([$this->row()]), $leaver);
        app(MemberImporter::class)->confirm($upload);
        $leaver->forceFill(['account_status' => User::STATUS_INACTIVE])->save();

        (new ImportMembers($upload->id, $leaver->id))->handle(app(MemberImporter::class));
        $this->assertNothingImported();
        Storage::disk('private')->assertMissing($upload->path);
    }

    public function test_the_confirmed_import_runs_on_the_queue(): void
    {
        Queue::fake();
        $upload = $this->upload($this->file([$this->row()]));
        $this->post("/admin/members/import/{$upload->uuid}/confirm");
        Queue::assertPushed(ImportMembers::class, fn (ImportMembers $job) => $job->fileUploadId === $upload->id && $job->userId === $this->admin->id);
        $this->assertNothingImported();
    }

    public function test_an_unconfirmed_file_is_never_imported_by_the_job(): void
    {
        $upload = $this->upload($this->file([$this->row()]));
        (new ImportMembers($upload->id, $this->admin->id))->handle(app(MemberImporter::class));
        $this->assertNothingImported();
    }

    public function test_a_confirmed_file_waiting_for_the_queue_survives_the_next_upload(): void
    {
        Queue::fake();
        $first = $this->upload($this->file([$this->row()]));
        $this->post("/admin/members/import/{$first->uuid}/confirm")->assertSessionHas('status');
        $this->post("/admin/members/import/{$first->uuid}/confirm")->assertNotFound();
        $this->delete("/admin/members/import/{$first->uuid}")->assertNotFound();
        $this->upload($this->file([$this->row(['mobile' => '9822200002', 'email' => 'b@example.test'])]));

        Storage::disk('private')->assertExists($first->path);
        $this->travel(25)->hours();
        $this->artisan('eams:member-files:prune');
        Storage::disk('private')->assertExists($first->path);

        Queue::assertPushed(ImportMembers::class, 1);
        (new ImportMembers($first->id, $this->admin->id))->handle(app(MemberImporter::class));
        $this->assertSame('Sunita Sharma', Member::query()->sole()->full_name);
    }

    public function test_unconfirmed_files_do_not_stay(): void
    {
        $first = $this->upload($this->file([$this->row()]));
        $second = $this->upload($this->file([$this->row()]));
        Storage::disk('private')->assertMissing($first->path);
        Storage::disk('private')->assertExists($second->path);

        $this->travel(25)->hours();
        $this->artisan('eams:member-files:prune')->assertSuccessful();
        Storage::disk('private')->assertMissing($second->path);
    }

    public function test_template_lists_the_columns_and_codes(): void
    {
        MembershipPlan::factory()->create(['code' => 'annual']);
        $response = $this->asAdmin($this->admin)->get('/admin/members/import/template')->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $book = (new XlsxReader)->load($path);
        $this->assertSame(MemberImporter::COLUMNS, $book->getSheet(0)->toArray()[0]);
        $codes = array_column($book->getSheet(1)->toArray(), 1);
        foreach (['test_gender', 'test_designation', 'other', 'annual'] as $code) {
            $this->assertContains($code, $codes);
        }
    }
}
