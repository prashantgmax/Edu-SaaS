<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\MasterOptionPlaceholderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 5: master CRUD, bilingual labels, inactive master handling,
 * audit log.
 */
class MasterOptionManagementTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
    }

    public function test_super_admin_adds_a_value_with_both_labels(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/masters/education_qualification', [
                'code' => ' B_Ed ', 'name_en' => ' B.Ed. ', 'name_hi' => 'बी.एड.', 'sort_order' => '4',
            ])
            ->assertRedirect(route('admin.masters.index', ['type' => 'education_qualification']))
            ->assertSessionHas('status', __('admin.masters.created'));

        $option = MasterOption::query()->where('type', 'education_qualification')->where('code', 'b_ed')->firstOrFail();
        $this->assertSame('B.Ed.', $option->name_en);
        $this->assertSame('बी.एड.', $option->name_hi);
        $this->assertSame(4, $option->sort_order);
        $this->assertTrue($option->is_active);
        $this->assertFalse($option->is_placeholder);

        $log = AdminActivityLog::query()->where('action', 'master.created')->sole();
        $this->assertSame('masters', $log->module);
        $this->assertSame('b_ed', $log->new_value['option_code']);
        $this->assertSame($this->admin->id, $log->actor_user_id);
    }

    public function test_both_labels_are_required_and_codes_are_validated(): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->post('/admin/masters/gender', ['code' => 'x', 'name_en' => 'X', 'name_hi' => ''])->assertSessionHasErrors('name_hi');
        $this->post('/admin/masters/gender', ['code' => 'x', 'name_en' => '', 'name_hi' => 'क'])->assertSessionHasErrors('name_en');
        $this->post('/admin/masters/gender', ['code' => '1bad', 'name_en' => 'X', 'name_hi' => 'क'])->assertSessionHasErrors('code');
        $this->post('/admin/masters/gender', ['code' => 'ok', 'name_en' => '=HYPERLINK("x")', 'name_hi' => 'क'])->assertSessionHasErrors('name_en');

        $this->assertSame(0, MasterOption::query()->count());
    }

    public function test_codes_are_unique_per_list_including_deleted_values(): void
    {
        MasterOption::factory()->create(['type' => 'gender', 'code' => 'male']);
        MasterOption::factory()->create(['type' => 'gender', 'code' => 'removed'])->delete();

        $this->actingAs($this->admin, 'admin');
        $this->post('/admin/masters/gender', ['code' => 'male', 'name_en' => 'M', 'name_hi' => 'पु'])->assertSessionHasErrors('code');
        $this->post('/admin/masters/gender', ['code' => 'removed', 'name_en' => 'R', 'name_hi' => 'र'])->assertSessionHasErrors('code');

        // The same code in another list is fine.
        $this->post('/admin/masters/profession', ['code' => 'male', 'name_en' => 'M', 'name_hi' => 'पु'])->assertSessionHasNoErrors();
    }

    public function test_unknown_list_types_are_not_routes(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->get('/admin/masters/religion/create')->assertNotFound();
        $this->post('/admin/masters/religion', ['code' => 'x', 'name_en' => 'X', 'name_hi' => 'क'])->assertNotFound();
        $this->get('/admin/masters?type=religion')->assertNotFound();
    }

    public function test_editing_a_placeholder_confirms_it_and_keeps_the_code(): void
    {
        $this->seed(MasterOptionPlaceholderSeeder::class);
        $option = MasterOption::query()->where('type', 'gender')->where('code', 'other')->firstOrFail();
        $this->assertTrue($option->is_placeholder);

        $this->actingAs($this->admin, 'admin')
            ->put("/admin/masters/options/{$option->id}", ['code' => 'changed', 'name_en' => 'Other', 'name_hi' => 'अन्य', 'sort_order' => 3])
            ->assertRedirect(route('admin.masters.index', ['type' => 'gender']));

        $option->refresh();
        $this->assertFalse($option->is_placeholder);
        $this->assertSame('other', $option->code);

        $log = AdminActivityLog::query()->where('action', 'master.updated')->sole();
        $this->assertTrue($log->old_value['is_placeholder']);
        $this->assertFalse($log->new_value['is_placeholder']);
    }

    public function test_labels_follow_the_interface_language(): void
    {
        $option = MasterOption::factory()->create(['type' => 'profession', 'name_en' => 'Teacher', 'name_hi' => 'शिक्षक']);

        $this->assertSame('Teacher', $option->localized('name', 'en'));
        $this->assertSame('शिक्षक', $option->localized('name', 'hi'));

        $this->admin->forceFill(['locale' => 'hi'])->save();
        $this->actingAs($this->admin, 'admin')
            ->get('/admin/masters?type=profession')
            ->assertOk()
            ->assertSee('शिक्षक')
            ->assertSee(__('admin.masters.types.profession', [], 'hi'));
    }

    public function test_inactive_values_are_hidden_from_forms_but_kept_on_records(): void
    {
        $active = MasterOption::factory()->create(['type' => 'profession', 'code' => 'teacher', 'sort_order' => 1]);
        $retired = MasterOption::factory()->create(['type' => 'profession', 'code' => 'retired_value', 'sort_order' => 2]);
        $member = Member::factory()->create(['profession_option_id' => $retired->id]);

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/masters/options/{$retired->id}/status", ['active' => '0'])
            ->assertSessionHas('status', __('admin.masters.deactivated'));

        $this->assertSame(['teacher'], MasterOption::query()->selectable('profession')->pluck('code')->all());
        $this->assertSame(['teacher'], MasterOption::optionsFor('profession')->pluck('code')->all());
        // Editing the member who already has it: the old value stays selectable.
        $this->assertSame(['teacher', 'retired_value'], MasterOption::optionsFor('profession', $member->profession_option_id)->pluck('code')->all());
        $this->assertSame('retired_value', $member->fresh()->profession->code);

        $this->post("/admin/masters/options/{$retired->id}/status", ['active' => '1']);
        $this->assertTrue($retired->fresh()->is_active);
        $this->assertSame(['master.deactivated', 'master.activated'], AdminActivityLog::query()->orderBy('id')->pluck('action')->all());
        $this->assertSame($active->id, MasterOption::optionsFor('profession')->first()->id);
    }

    public function test_values_in_use_cannot_be_deleted(): void
    {
        $used = MasterOption::factory()->create(['type' => 'gender', 'code' => 'used']);
        $unused = MasterOption::factory()->create(['type' => 'gender', 'code' => 'unused']);
        Member::factory()->create(['gender_option_id' => $used->id]);

        $this->actingAs($this->admin, 'admin');
        $this->delete("/admin/masters/options/{$used->id}")->assertSessionHas('error', __('admin.masters.errors.in_use'));
        $this->delete("/admin/masters/options/{$unused->id}")->assertSessionHas('status', __('admin.masters.deleted'));

        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($unused);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'master.deleted')->count());
    }

    public function test_officers_cannot_manage_masters(): void
    {
        $option = MasterOption::factory()->create();

        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->actingAs($officer, 'admin');
            $this->get('/admin/masters')->assertForbidden();
            $this->post('/admin/masters/gender', ['code' => 'x', 'name_en' => 'X', 'name_hi' => 'क'])->assertForbidden();
            $this->put("/admin/masters/options/{$option->id}", ['name_en' => 'X', 'name_hi' => 'क'])->assertForbidden();
            $this->delete("/admin/masters/options/{$option->id}")->assertForbidden();
        }

        $this->assertSame(1, MasterOption::query()->count());
    }

    public function test_screens_render(): void
    {
        $this->seed(MasterOptionPlaceholderSeeder::class);
        $option = MasterOption::query()->firstOrFail();

        $this->actingAs($this->admin, 'admin');
        foreach (MasterOption::TYPES as $type) {
            $this->get("/admin/masters?type={$type}")->assertOk()->assertSee(__('admin.masters.types.'.$type));
            $this->get("/admin/masters/{$type}/create")->assertOk();
        }
        $this->get("/admin/masters/options/{$option->id}/edit")->assertOk()->assertSee($option->name_hi);
        $this->get('/admin/masters')->assertSee(__('admin.masters.placeholder_notice', ['count' => 9]));
    }
}
