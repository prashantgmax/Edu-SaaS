<?php

namespace Tests\Concerns;

use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\VerificationService;

/**
 * Submitted and approved members through the real application and
 * verification services. Use with BuildsApplications and CreatesAdmins.
 */
trait ApprovesMembers
{
    protected function submittedMember(?MembershipPlan $plan = null, array $userAttributes = []): Member
    {
        $user = $this->applicant($userAttributes);
        $member = $this->completeDraft($user, $plan ?? MembershipPlan::factory()->free()->create(['validity_months' => 12]));

        return app(MembershipApplicationService::class)->submit($member, $user)->fresh();
    }

    protected function approvedMember(User $admin, ?MembershipPlan $plan = null, array $userAttributes = []): Member
    {
        $member = $this->submittedMember($plan, $userAttributes);
        $service = app(VerificationService::class);
        $service->startVerification($member, $admin);
        foreach ([MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF] as $type) {
            $service->reviewDocument($member, $member->currentDocument($type), true, null, $admin);
        }
        $service->approve($member, $admin);

        return $member->fresh();
    }

    protected function asAdmin(User $admin): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    protected function asMember(Member $member): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($member->user->fresh(), 'web');
    }
}
