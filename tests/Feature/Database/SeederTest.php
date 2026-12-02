<?php

namespace Tests\Feature\Database;

use App\Models\ElectionLevel;
use App\Models\MasterOption;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\SupportTicketCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2 seeders: roles, permissions, National level, SRS positions, support
 * categories, master placeholders, Super Admin from environment.
 */
class SeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['eams.super_admin' => ['name' => null, 'email' => null, 'mobile' => null, 'password' => null]]);
    }

    public function test_seeds_exactly_the_five_srs_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['super_admin', 'election_officer', 'verification_officer', 'member', 'candidate'],
            Role::query()->pluck('slug')->all(),
        );
        $this->assertSame(
            ['election_officer', 'super_admin', 'verification_officer'],
            Role::query()->where('is_admin_role', true)->orderBy('slug')->pluck('slug')->all(),
        );
        $this->assertSame(5, Role::query()->where('is_system', true)->count());
    }

    public function test_seeds_every_configured_permission_and_grants_all_to_super_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expected = [];
        foreach (config('rbac.permissions') as $group => $abilities) {
            foreach ($abilities as $ability) {
                $expected[] = "{$group}.{$ability}";
            }
        }

        $this->assertEqualsCanonicalizing($expected, Permission::query()->pluck('slug')->all());

        $superAdmin = Role::query()->where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $this->assertSame(count($expected), $superAdmin->permissions()->count());

        // Officer roles get the PROPOSED defaults (config/rbac.php); member roles get none.
        foreach ([Role::ELECTION_OFFICER, Role::VERIFICATION_OFFICER] as $slug) {
            $this->assertEqualsCanonicalizing(
                config("rbac.default_grants.{$slug}"),
                Role::query()->where('slug', $slug)->firstOrFail()->permissions()->pluck('slug')->all(),
            );
        }
        foreach ([Role::MEMBER, Role::CANDIDATE] as $slug) {
            $this->assertSame(0, Role::query()->where('slug', $slug)->firstOrFail()->permissions()->count());
        }
    }

    public function test_reseeding_never_re_adds_a_removed_officer_grant_but_tops_up_super_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $officer = Role::query()->where('slug', Role::ELECTION_OFFICER)->firstOrFail();
        $officer->permissions()->detach(Permission::query()->where('slug', 'voters.freeze')->value('id'));
        $superAdmin = Role::query()->where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $superAdmin->permissions()->detach(Permission::query()->where('slug', 'audit.view')->value('id'));

        $this->seed(DatabaseSeeder::class);

        $this->assertNotContains('voters.freeze', $officer->permissions()->pluck('slug')->all());
        $this->assertContains('audit.view', $superAdmin->permissions()->pluck('slug')->all());
    }

    public function test_seeds_only_the_national_level_and_the_three_srs_positions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['national'], ElectionLevel::query()->pluck('code')->all());
        $this->assertSame(
            ['national_president', 'vice_president', 'general_secretary'],
            Position::query()->orderBy('sort_order')->pluck('code')->all(),
        );
        $this->assertSame('राष्ट्रीय अध्यक्ष', Position::query()->where('code', 'national_president')->value('name_hi'));
    }

    public function test_seeds_exactly_the_six_support_categories_in_srs_order(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            ['registration', 'membership', 'payment', 'nomination', 'voting', 'other'],
            SupportTicketCategory::query()->orderBy('sort_order')->pluck('code')->all(),
        );
    }

    public function test_master_values_are_flagged_as_placeholders(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (MasterOption::TYPES as $type) {
            $this->assertGreaterThan(0, MasterOption::query()->where('type', $type)->count(), $type);
        }
        $this->assertSame(0, MasterOption::query()->where('is_placeholder', false)->count());
    }

    public function test_seeding_is_idempotent_and_never_overwrites_admin_edits(): void
    {
        $this->seed(DatabaseSeeder::class);

        MasterOption::query()->where('type', 'gender')->where('code', 'other')->update(['name_en' => 'Edited by admin']);
        Position::query()->where('code', 'vice_president')->update(['name_hi' => 'संपादित']);

        $counts = fn () => [Role::count(), Permission::count(), Position::count(), MasterOption::count(), SupportTicketCategory::count()];
        $before = $counts();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($before, $counts());
        $this->assertSame('Edited by admin', MasterOption::query()->where('type', 'gender')->where('code', 'other')->value('name_en'));
        $this->assertSame('संपादित', Position::query()->where('code', 'vice_president')->value('name_hi'));
    }

    public function test_no_user_is_created_without_super_admin_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->count());
    }

    public function test_super_admin_is_created_from_environment_with_hashed_password(): void
    {
        config(['eams.super_admin' => [
            'name' => 'Chief Admin', 'email' => 'chief.admin@example.org',
            'mobile' => '+919812345678', 'password' => 'A-long-test-passphrase-42',
        ]]);

        $this->seed(DatabaseSeeder::class);

        $user = User::query()->where('email', 'chief.admin@example.org')->firstOrFail();
        $this->assertSame(Role::SUPER_ADMIN, $user->role->slug);
        $this->assertTrue(Hash::check('A-long-test-passphrase-42', $user->password));
        $this->assertNotSame('A-long-test-passphrase-42', $user->password);
        $this->assertSame('+919812345678', $user->mobile);
    }

    public function test_reseeding_never_changes_an_existing_super_admin_password(): void
    {
        config(['eams.super_admin' => [
            'name' => 'Chief Admin', 'email' => 'chief.admin@example.org', 'mobile' => null,
            'password' => 'A-long-test-passphrase-42',
        ]]);
        $this->seed(DatabaseSeeder::class);

        config(['eams.super_admin.password' => 'Another-long-passphrase-99']);
        $this->seed(DatabaseSeeder::class);

        $user = User::query()->where('email', 'chief.admin@example.org')->firstOrFail();
        $this->assertTrue(Hash::check('A-long-test-passphrase-42', $user->password));
        $this->assertSame(1, User::query()->count());
    }

    public function test_weak_super_admin_password_is_refused_without_echoing_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['eams.super_admin' => ['name' => 'Chief', 'email' => 'chief@example.org', 'mobile' => null, 'password' => 'short']]);

        try {
            (new SuperAdminSeeder)->run();
            $this->fail('A weak password must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
            $this->assertStringNotContainsString('short', $e->getMessage());
        }

        $this->assertSame(0, User::query()->count());
    }
}
