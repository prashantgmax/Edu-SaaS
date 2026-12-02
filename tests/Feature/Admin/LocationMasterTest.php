<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\Location;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Location Master: address reference only (C-02). CRUD, database rules,
 * delete guards, PIN lookup.
 */
class LocationMasterTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
    }

    public function test_super_admin_builds_state_district_and_pin(): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->post('/admin/locations', ['name_en' => 'Madhya Pradesh', 'name_hi' => 'मध्य प्रदेश'])
            ->assertRedirect(route('admin.locations.index'));
        $state = Location::query()->where('level', 'state')->sole();

        $this->post('/admin/locations', ['parent_id' => $state->id, 'name_en' => 'Bhopal', 'name_hi' => ''])
            ->assertRedirect(route('admin.locations.index', ['parent' => $state->id]));
        $district = Location::query()->where('level', 'district')->sole();
        $this->assertSame($state->id, $district->parent_id);
        $this->assertNull($district->name_hi);

        $this->post('/admin/locations', ['parent_id' => $district->id, 'pin_code' => ' 462001 '])
            ->assertRedirect(route('admin.locations.index', ['parent' => $district->id]));
        $pin = Location::query()->where('level', 'pin_code')->sole();
        $this->assertSame('462001', $pin->code);
        $this->assertSame($district->id, $pin->parent_id);

        $this->assertSame(['location.created', 'location.created', 'location.created'], AdminActivityLog::query()->pluck('action')->all());
        $this->assertSame('462001', AdminActivityLog::query()->orderByDesc('id')->first()->new_value['location_code']);
        $this->assertSame('मध्य प्रदेश', $state->localized('name', 'hi'));
        $this->assertSame('Bhopal', $district->localized('name', 'hi')); // falls back to English

        // Browsing shows each level.
        $this->get('/admin/locations')->assertOk()->assertSee('Madhya Pradesh');
        $this->get("/admin/locations?parent={$state->id}")->assertOk()->assertSee('Bhopal');
        $this->get("/admin/locations?parent={$district->id}")->assertOk()->assertSee('462001');
        $this->get('/admin/locations?q=4620')->assertOk()->assertSee('462001');
    }

    public function test_names_are_unique_within_a_parent_ignoring_case(): void
    {
        $state = Location::factory()->create(['name_en' => 'Kerala']);
        $other = Location::factory()->create(['name_en' => 'Karnataka']);
        Location::factory()->district($state)->create(['name_en' => 'Ernakulam']);

        $this->actingAs($this->admin, 'admin');
        $this->post('/admin/locations', ['name_en' => 'KERALA'])->assertSessionHas('error', __('admin.locations.errors.duplicate'));
        $this->post('/admin/locations', ['parent_id' => $state->id, 'name_en' => 'ernakulam'])->assertSessionHas('error', __('admin.locations.errors.duplicate'));
        // The same district name under another state is allowed.
        $this->post('/admin/locations', ['parent_id' => $other->id, 'name_en' => 'Ernakulam'])->assertSessionHas('status');

        $this->assertSame(2, Location::query()->where('level', 'district')->count());
    }

    public function test_database_enforces_the_location_rules(): void
    {
        $state = Location::factory()->create(['name_en' => 'Goa']);
        $district = Location::factory()->district($state)->create(['name_en' => 'North Goa']);
        Location::factory()->pinCode($district, '403001')->create();

        $attempts = [
            'duplicate state name' => ['level' => 'state', 'parent_id' => null, 'code' => null, 'name_en' => 'goa'],
            'state with a parent' => ['level' => 'state', 'parent_id' => $state->id, 'code' => null, 'name_en' => 'X'],
            'district without a parent' => ['level' => 'district', 'parent_id' => null, 'code' => null, 'name_en' => 'Y'],
            'unknown level' => ['level' => 'block', 'parent_id' => $district->id, 'code' => null, 'name_en' => 'Z'],
            'bad PIN' => ['level' => 'pin_code', 'parent_id' => $district->id, 'code' => '012345', 'name_en' => '012345'],
            'PIN without code' => ['level' => 'pin_code', 'parent_id' => $district->id, 'code' => null, 'name_en' => 'none'],
            'duplicate PIN in district' => ['level' => 'pin_code', 'parent_id' => $district->id, 'code' => '403001', 'name_en' => '403001'],
        ];

        foreach ($attempts as $label => $row) {
            try {
                DB::transaction(fn () => DB::table('locations')->insert($row + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
                $this->fail("MySQL accepted: {$label}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(3, Location::query()->count());
    }

    public function test_re_adding_a_deleted_place_restores_it(): void
    {
        $state = Location::factory()->create(['name_en' => 'Punjab', 'is_active' => false]);
        $state->delete();

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/locations', ['name_en' => 'punjab', 'name_hi' => 'पंजाब'])
            ->assertSessionHas('status');

        $restored = Location::query()->where('level', 'state')->sole();
        $this->assertSame($state->id, $restored->id);
        $this->assertTrue($restored->is_active);
        $this->assertSame('Punjab', $restored->name_en);
        $this->assertSame('पंजाब', $restored->name_hi);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'location.restored')->count());
    }

    public function test_rename_is_audited_and_pin_codes_are_fixed(): void
    {
        $state = Location::factory()->create(['name_en' => 'Orissa']);
        $district = Location::factory()->district($state)->create();
        $pin = Location::factory()->pinCode($district, '751001')->create();

        $this->actingAs($this->admin, 'admin')
            ->put("/admin/locations/{$state->id}", ['name_en' => 'Odisha', 'name_hi' => 'ओडिशा'])
            ->assertRedirect(route('admin.locations.index'));

        $this->assertSame('Odisha', $state->fresh()->name_en);
        $log = AdminActivityLog::query()->where('action', 'location.updated')->sole();
        $this->assertSame('Orissa', $log->old_value['name_en']);
        $this->assertSame('Odisha', $log->new_value['name_en']);

        $this->get("/admin/locations/{$pin->id}/edit")->assertNotFound();
        $this->put("/admin/locations/{$pin->id}", ['pin_code' => '751002'])->assertSessionHas('error', __('admin.locations.errors.pin_fixed'));
        $this->assertSame('751001', $pin->fresh()->code);
    }

    public function test_nothing_can_be_added_under_a_pin_code(): void
    {
        $pin = Location::factory()->pinCode()->create();

        $this->actingAs($this->admin, 'admin');
        $this->get("/admin/locations/create?parent={$pin->id}")->assertNotFound();
        $this->post('/admin/locations', ['parent_id' => $pin->id, 'name_en' => 'Street'])->assertSessionHasErrors('parent_id');
    }

    public function test_places_with_children_or_used_pins_cannot_be_deleted(): void
    {
        $state = Location::factory()->create();
        $district = Location::factory()->district($state)->create();
        $usedPin = Location::factory()->pinCode($district, '110001')->create();
        $freePin = Location::factory()->pinCode($district, '110002')->create();

        $address = new MemberAddress(['address' => 'Test address', 'pin_code' => '110001']);
        $address->forceFill(['member_id' => Member::factory()->create()->id, 'type' => 'primary', 'location_id' => $usedPin->id])->save();

        $this->actingAs($this->admin, 'admin');
        $this->delete("/admin/locations/{$state->id}")->assertSessionHas('error', __('admin.locations.errors.has_children'));
        $this->delete("/admin/locations/{$usedPin->id}")->assertSessionHas('error', __('admin.locations.errors.in_use'));
        $this->delete("/admin/locations/{$freePin->id}")->assertSessionHas('status', __('admin.locations.deleted'));

        $this->assertSoftDeleted($freePin);
        $this->assertNotSoftDeleted($usedPin);
        $this->assertNotSoftDeleted($state);
    }

    public function test_pin_lookup_returns_only_fully_active_entries(): void
    {
        $state = Location::factory()->create(['name_en' => 'Telangana']);
        $districtA = Location::factory()->district($state)->create(['name_en' => 'Hyderabad']);
        $districtB = Location::factory()->district($state)->create(['name_en' => 'Rangareddy']);
        Location::factory()->pinCode($districtA, '500001')->create();
        Location::factory()->pinCode($districtB, '500001')->create(); // one PIN in two districts

        $this->assertCount(2, Location::lookupPin('500001'));
        $this->assertSame('Telangana', Location::lookupPin('500001')->first()->parent->parent->name_en);

        $districtB->forceFill(['is_active' => false])->save();
        $this->assertSame(['Hyderabad'], Location::lookupPin('500001')->map(fn ($p) => $p->parent->name_en)->all());

        $state->forceFill(['is_active' => false])->save();
        $this->assertCount(0, Location::lookupPin('500001'));
        $this->assertCount(0, Location::lookupPin('050001'));
        $this->assertCount(0, Location::lookupPin('5000'));
    }

    public function test_deactivation_is_audited_and_officers_are_blocked(): void
    {
        $state = Location::factory()->create();

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/locations/{$state->id}/status", ['active' => '0'])
            ->assertSessionHas('status', __('admin.locations.deactivated'));
        $this->assertFalse($state->fresh()->is_active);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'location.deactivated')->count());

        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->actingAs($officer, 'admin');
            $this->get('/admin/locations')->assertForbidden();
            $this->post('/admin/locations', ['name_en' => 'X'])->assertForbidden();
            $this->get('/admin/locations/import')->assertForbidden();
            $this->delete("/admin/locations/{$state->id}")->assertForbidden();
        }
    }

    public function test_locations_are_not_used_for_scoping(): void
    {
        // C-02: nothing outside addresses refers to the Location Master.
        $referencing = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'locations'");

        $pairs = array_map(fn ($r) => $r->t.'.'.$r->c, $referencing);
        sort($pairs);
        $this->assertSame(['locations.parent_id', 'member_addresses.location_id'], $pairs);
    }
}
