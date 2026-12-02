<?php

namespace Tests\Concerns;

use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use Illuminate\Http\UploadedFile;

/**
 * Test helpers for the membership application (Phase 6). Values are test
 * data only — real dropdown values and plans are business decisions.
 */
trait BuildsApplications
{
    /** @var array<string, MasterOption> */
    protected array $options = [];

    protected function createMasterOptions(): void
    {
        foreach ([
            'gender' => ['test_gender', 'Test gender', 'परीक्षण लिंग'],
            'education_qualification' => ['test_qualification', 'Test qualification', 'परीक्षण योग्यता'],
            'profession' => ['test_profession', 'Test profession', 'परीक्षण व्यवसाय'],
            'designation' => ['test_designation', 'Test designation', 'परीक्षण पदनाम'],
        ] as $type => [$code, $en, $hi]) {
            $this->options[$type] = MasterOption::factory()->create(['type' => $type, 'code' => $code, 'name_en' => $en, 'name_hi' => $hi]);
        }

        $this->options['designation_other'] = MasterOption::factory()->create(['type' => 'designation', 'code' => 'other', 'name_en' => 'Other', 'name_hi' => 'अन्य']);
    }

    protected function applicant(array $attributes = []): User
    {
        return User::factory()->withMobile()->create($attributes);
    }

    /**
     * Valid personal-information form data (all SRS §4.1 fields 1–4, 7–13).
     *
     * @return array<string, mixed>
     */
    protected function personalData(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Asha Kumari Verma',
            'father_or_husband_name' => 'Ramesh Verma',
            'date_of_birth' => '1985-07-15',
            'gender_option_id' => $this->options['gender']->id,
            'address' => "House 12, Test Colony\nTest City",
            'pin_code' => '462001',
            'education_qualification_option_id' => $this->options['education_qualification']->id,
            'profession_option_id' => $this->options['profession']->id,
            'institution_name' => 'Government Higher Secondary School',
            'designation_option_id' => $this->options['designation']->id,
            'designation_other' => '',
            'experience_years' => '12',
        ], $overrides);
    }

    protected function photo(string $name = 'photo.jpg', int $width = 400, int $height = 400): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    protected function identityPdf(string $name = 'id-proof.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    /**
     * A Draft with every field, both documents and the given plan.
     */
    protected function completeDraft(User $user, MembershipPlan $plan): Member
    {
        $service = app(MembershipApplicationService::class);
        $member = $service->start($user);

        $data = $this->personalData();
        $data['designation_other'] = null;
        $service->savePersonal($member, $data);
        $service->storeDocument($member, MemberDocument::TYPE_PROFILE_PHOTO, $this->photo(), $user);
        $service->storeDocument($member, MemberDocument::TYPE_IDENTITY_PROOF, $this->identityPdf(), $user);
        $service->choosePlan($member, $plan);

        return $member->fresh();
    }
}
