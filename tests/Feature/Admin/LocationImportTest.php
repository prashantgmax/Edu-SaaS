<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\Location;
use App\Models\User;
use App\Services\ReferenceData\LocationImporter;
use App\Services\ReferenceData\LocationImportFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 5 "Location import": CSV, all-or-nothing, idempotent.
 */
class LocationImportTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    private const CSV = "state_en,state_hi,district_en,district_hi,pin_code\r\n"
        ."Madhya Pradesh,मध्य प्रदेश,Bhopal,भोपाल,462001\r\n"
        ."Madhya Pradesh,मध्य प्रदेश,Bhopal,भोपाल,462003\r\n"
        ."madhya pradesh,,Indore,इंदौर,452001\r\n"
        ."\"Jammu & Kashmir\",जम्मू और कश्मीर,Srinagar,,190001\r\n"
        ."\r\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
    }

    private function upload(string $content, array $extra = [], string $name = 'locations.csv'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin, 'admin')
            ->post('/admin/locations/import', ['file' => UploadedFile::fake()->createWithContent($name, $content)] + $extra);
    }

    private function counts(): array
    {
        return Location::query()->selectRaw('level, count(*) as n')->groupBy('level')->pluck('n', 'level')->map(fn ($n) => (int) $n)->all();
    }

    public function test_a_valid_file_builds_the_hierarchy(): void
    {
        $this->upload(self::CSV)
            ->assertRedirect(route('admin.locations.import'))
            ->assertSessionHas('status', __('admin.locations.import.done'))
            ->assertSessionHas('import_result');

        $this->assertEquals(['state' => 2, 'district' => 3, 'pin_code' => 4], $this->counts());

        $mp = Location::query()->where('level', 'state')->where('name_en', 'Madhya Pradesh')->sole();
        $this->assertSame('मध्य प्रदेश', $mp->name_hi);
        $this->assertSame(['Bhopal', 'Indore'], $mp->children()->orderBy('name_en')->pluck('name_en')->all());
        $this->assertSame('Jammu & Kashmir', Location::query()->where('level', 'state')->where('name_en', 'like', 'Jammu%')->value('name_en'));

        $result = session('import_result');
        $this->assertSame(4, $result['rows']);
        $this->assertSame(['state' => 2, 'district' => 3, 'pin_code' => 4], $result['created']);

        $log = AdminActivityLog::query()->where('action', 'locations.imported')->sole();
        $this->assertSame('locations.csv', $log->new_value['source']);
        $this->assertSame($this->admin->id, $log->actor_user_id);

        $this->get('/admin/locations/import')->assertOk();
    }

    public function test_reimporting_changes_nothing_and_only_fills_missing_hindi(): void
    {
        $this->upload(self::CSV);
        $before = Location::query()->orderBy('id')->get(['id', 'name_en', 'name_hi', 'is_active'])->toArray();

        $srinagar = Location::query()->where('name_en', 'Srinagar')->sole();
        $bhopal = Location::query()->where('name_en', 'Bhopal')->sole();
        $bhopal->forceFill(['is_active' => false, 'name_hi' => 'भोपाल (संपादित)'])->save();

        $csv = "pin_code,district_en,state_en,district_hi\r\n"   // column order is free
            ."190001,Srinagar,Jammu & Kashmir,श्रीनगर\r\n"
            ."462001,Bhopal,Madhya Pradesh,भोपाल\r\n";
        $this->upload($csv)->assertSessionHas('status');

        $this->assertSame(count($before), Location::query()->count());
        $this->assertSame('श्रीनगर', $srinagar->fresh()->name_hi);            // was empty → filled
        $this->assertSame('भोपाल (संपादित)', $bhopal->fresh()->name_hi);   // admin edit kept
        $this->assertFalse($bhopal->fresh()->is_active);                   // status kept

        $result = session('import_result');
        $this->assertSame(['state' => 0, 'district' => 0, 'pin_code' => 0], $result['created']);
        $this->assertSame(['state' => 2, 'district' => 2, 'pin_code' => 2], $result['existing']);
        $this->assertSame(1, $result['hindi_filled']);
    }

    public function test_deleted_places_are_restored(): void
    {
        $this->upload(self::CSV);
        $pin = Location::query()->where('code', '452001')->sole();
        $pin->delete();

        $this->upload(self::CSV);

        $this->assertNotSoftDeleted($pin);
        $this->assertSame(['state' => 0, 'district' => 0, 'pin_code' => 1], session('import_result')['restored']);
    }

    public function test_any_invalid_row_rejects_the_whole_file_with_line_numbers(): void
    {
        $csv = "state_en,district_en,pin_code\n"
            ."Kerala,Ernakulam,682001\n"
            .",Thrissur,680001\n"
            ."Kerala,=cmd,680002\n"
            ."Kerala,Kollam,012345\n"
            ."Kerala,Kollam\n";

        $this->upload($csv)
            ->assertRedirect(route('admin.locations.import'))
            ->assertSessionHas('error', __('admin.locations.import.rejected', ['count' => 4]));

        $errors = session('import_errors');
        $this->assertCount(4, $errors);
        $this->assertStringContainsString(__('admin.locations.import.errors.line', ['line' => 3, 'message' => '']), $errors[0]);
        $this->assertStringStartsWith(__('admin.locations.import.errors.line', ['line' => 6, 'message' => '']), $errors[3]);

        $this->assertSame(0, Location::query()->count());
        $this->assertSame(0, AdminActivityLog::query()->count());
    }

    public function test_header_problems_are_reported(): void
    {
        $this->upload("state,district_en,pin_code,pin_code\nKerala,Ernakulam,682001,682001\n")
            ->assertSessionHas('import_errors', [
                __('admin.locations.import.errors.unknown_columns', ['columns' => 'state']),
                __('admin.locations.import.errors.missing_columns', ['columns' => 'state_en']),
                __('admin.locations.import.errors.duplicate_columns', ['columns' => 'pin_code']),
            ]);

        $this->assertSame(0, Location::query()->count());
    }

    public function test_bom_is_accepted_and_non_utf8_is_rejected(): void
    {
        $this->upload("\xEF\xBB\xBFstate_en,district_en,pin_code\nGoa,North Goa,403001\n")->assertSessionHas('status');
        $this->assertSame(3, Location::query()->count());

        $this->upload("state_en,district_en,pin_code\nGo\xE9,North,403002\n")
            ->assertSessionHas('import_errors', [__('admin.locations.import.errors.encoding')]);
        $this->assertSame(3, Location::query()->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->upload(self::CSV, ['dry_run' => '1'])
            ->assertSessionHas('status', __('admin.locations.import.checked'));

        $this->assertSame(['state' => 2, 'district' => 3, 'pin_code' => 4], session('import_result')['created']);
        $this->assertSame(0, Location::query()->count());
        $this->assertSame(0, AdminActivityLog::query()->count());
    }

    public function test_web_row_limit_and_file_type(): void
    {
        config(['eams.location_import.max_rows_web' => 2]);
        $this->upload(self::CSV)->assertSessionHas('import_errors', [__('admin.locations.import.errors.too_many_rows', ['max' => 2])]);

        $this->upload(self::CSV, [], 'locations.xlsx')->assertSessionHasErrors('file');
        $this->upload("state_en,district_en,pin_code\n")->assertSessionHas('import_errors', [__('admin.locations.import.errors.empty')]);

        $this->assertSame(0, Location::query()->count());
    }

    public function test_template_download_has_only_the_header(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->get('/admin/locations/import/template')->assertOk();

        $this->assertSame("state_en,state_hi,district_en,district_hi,pin_code\r\n", $response->getContent());
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_console_command_imports_large_files_without_the_web_limit(): void
    {
        config(['eams.location_import.max_rows_web' => 1]);
        $path = sys_get_temp_dir().'/eams-locations-'.uniqid().'.csv';
        file_put_contents($path, self::CSV);

        try {
            $this->artisan('eams:import-locations', ['file' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertSame(0, Location::query()->count());

            $this->artisan('eams:import-locations', ['file' => $path])->assertSuccessful();
            $this->assertSame(9, Location::query()->count());

            $log = AdminActivityLog::query()->where('action', 'locations.imported')->sole();
            $this->assertNull($log->actor_user_id);
        } finally {
            @unlink($path);
        }

        $this->artisan('eams:import-locations', ['file' => $path])->assertFailed();
    }

    public function test_importer_reports_case_variants_inside_one_file_once(): void
    {
        $path = sys_get_temp_dir().'/eams-locations-'.uniqid().'.csv';
        file_put_contents($path, "state_en,district_en,pin_code\nGoa,North Goa,403001\nGOA,north goa,403002\n");

        try {
            $result = app(LocationImporter::class)->import($path, $this->admin);
        } finally {
            @unlink($path);
        }

        $this->assertSame(['state' => 1, 'district' => 1, 'pin_code' => 2], $result->created);
        $this->assertSame(1, Location::query()->where('level', 'state')->count());
    }

    public function test_unreadable_file_fails_cleanly(): void
    {
        $this->expectException(LocationImportFailed::class);
        app(LocationImporter::class)->import(sys_get_temp_dir().'/does-not-exist-'.uniqid().'.csv', $this->admin);
    }
}
