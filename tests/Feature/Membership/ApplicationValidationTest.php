<?php

namespace Tests\Feature\Membership;

use App\Models\Location;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\TestCase;

/**
 * Roadmap Phase 6 "Validation of each field" (server side, both languages).
 * No age, eligibility or experience rule is invented (BD-02).
 */
class ApplicationValidationTest extends TestCase
{
    use BuildsApplications, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->createMasterOptions();
        $this->user = $this->applicant();
        $this->actingAs($this->user, 'web')->post('/member/application');
    }

    private function assertRejected(string $field, mixed $value): void
    {
        $this->put('/member/application/personal', $this->personalData([$field => $value]))
            ->assertSessionHasErrors($field);
    }

    private function assertAccepted(array $overrides): void
    {
        $this->put('/member/application/personal', $this->personalData($overrides))->assertSessionHasNoErrors();
    }

    public function test_every_field_is_validated(): void
    {
        $invalid = [
            'full_name' => ['Asha1', '=Asha', str_repeat('a', 151), 'Asha<b>'],
            'father_or_husband_name' => ['R@mesh', '1Ramesh'],
            'date_of_birth' => ['15-07-1985', '2999-01-01', now()->format('Y-m-d'), '1899-12-31', 'yesterday'],
            'gender_option_id' => [999999, 'abc'],
            'address' => [str_repeat('x', 501), "Line\x07bell"],
            'pin_code' => ['46200', '4620011', '062001', 'ABCDEF'],
            'education_qualification_option_id' => [999999],
            'profession_option_id' => [999999],
            'institution_name' => ['=cmd()', str_repeat('x', 201)],
            'designation_option_id' => [999999],
            'experience_years' => ['-1', '61', '2.5', 'ten'],
        ];

        foreach ($invalid as $field => $values) {
            foreach ($values as $value) {
                $this->assertRejected($field, $value);
            }
        }

        $this->assertNull(Member::query()->sole()->full_name);
    }

    public function test_valid_values_in_both_scripts_are_accepted(): void
    {
        $this->assertAccepted(['full_name' => 'आशा कुमारी वर्मा', 'father_or_husband_name' => 'रमेश वर्मा', 'institution_name' => 'राजकीय उच्चतर माध्यमिक विद्यालय']);
        $this->assertSame('आशा कुमारी वर्मा', Member::query()->sole()->full_name);

        $this->assertAccepted(['experience_years' => '0']); // no experience is valid (BD-02, C-24)
        $this->assertSame(0, Member::query()->sole()->experience_years);
    }

    public function test_options_must_come_from_the_right_list(): void
    {
        // A profession value is not a valid gender.
        $this->assertRejected('gender_option_id', $this->options['profession']->id);
    }

    public function test_inactive_values_are_refused_for_new_choices_but_kept_on_the_draft(): void
    {
        $this->assertAccepted([]);
        $this->options['gender']->forceFill(['is_active' => false])->save();

        // The value already saved on this draft stays valid ...
        $this->assertAccepted([]);
        $this->get('/member/application/personal')->assertSee('Test gender');

        // ... but a different inactive value cannot be chosen.
        $retired = MasterOption::factory()->inactive()->create(['type' => 'gender', 'code' => 'retired']);
        $this->assertRejected('gender_option_id', $retired->id);
    }

    public function test_other_designation_needs_its_text(): void
    {
        $other = $this->options['designation_other']->id;

        $this->put('/member/application/personal', $this->personalData(['designation_option_id' => $other, 'designation_other' => '']))
            ->assertSessionHasErrors('designation_other');

        $this->assertAccepted(['designation_option_id' => $other, 'designation_other' => 'Lecturer (Contract)']);
        $this->assertSame('Lecturer (Contract)', Member::query()->sole()->designation_other);

        // Choosing a listed designation clears the free text.
        $this->assertAccepted(['designation_other' => 'ignored']);
        $this->assertNull(Member::query()->sole()->designation_other);
    }

    public function test_pin_code_is_linked_to_the_location_master_when_it_is_unambiguous(): void
    {
        $state = Location::factory()->create(['name_en' => 'Madhya Pradesh']);
        $district = Location::factory()->district($state)->create(['name_en' => 'Bhopal']);
        $pin = Location::factory()->pinCode($district, '462001')->create();

        $this->assertAccepted([]);
        $address = Member::query()->sole()->address;
        $this->assertSame($pin->id, $address->location_id);
        $this->get('/member/application/personal')->assertSee(__('membership.application.pin_found', ['place' => 'Bhopal, Madhya Pradesh']));

        // Unknown PIN: accepted with a warning (C-02 default) and not linked.
        $this->assertAccepted(['pin_code' => '110001']);
        $this->assertNull(Member::query()->sole()->address->location_id);
        $this->get('/member/application/personal')->assertSee(__('membership.application.pin_unknown_warning'));

        // Policy "reject": unknown PINs are refused.
        config(['eams.registration.unknown_pin' => 'reject']);
        $this->assertRejected('pin_code', '110002');
        $this->assertAccepted(['pin_code' => '462001']);
    }

    public function test_only_the_srs_fields_are_stored(): void
    {
        $this->put('/member/application/personal', $this->personalData([
            'status' => 'approved', 'membership_id' => 'HACK-1', 'registration_reference' => 'REG-HACKED0000', 'user_id' => 999, 'religion' => 'x',
        ]))->assertSessionHasNoErrors();

        $member = Member::query()->sole();
        $this->assertSame('draft', $member->status->value);
        $this->assertNull($member->membership_id);
        $this->assertNull($member->registration_reference);
        $this->assertSame($this->user->id, $member->user_id);
    }
}
