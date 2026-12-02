<?php

namespace App\Http\Controllers\Member;

use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\ProfileUpdateRequest;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\MemberManagementService;
use App\Services\Membership\MemberProfileWriter;
use App\Services\Membership\MembershipApplicationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "My Profile" and "Edit Profile" (SRS §6). Always the signed-in member's own
 * record — no id in the URL.
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $member = $this->member($request);
        $member?->load(['user', 'gender', 'educationQualification', 'profession', 'designation', 'address.location.parent.parent']);

        return view('member.profile.show', [
            'user' => $this->user($request),
            'member' => $member,
            'photo' => $member?->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->load('fileUpload'),
            'identity' => $member?->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)?->load('fileUpload'),
        ]);
    }

    public function edit(Request $request, MemberProfileWriter $profile): View|RedirectResponse
    {
        $member = $this->member($request);
        if ($member === null || $member->isDraft()) {
            return redirect()->route($member === null ? 'member.application.show' : 'member.application.personal');
        }

        $fields = $member->status === MembershipStatus::Approved ? MemberManagementService::selfEditableFields() : [];
        $lists = [
            'education_qualification_option_id' => MasterOption::TYPE_EDUCATION_QUALIFICATION,
            'profession_option_id' => MasterOption::TYPE_PROFESSION,
            'designation_option_id' => MasterOption::TYPE_DESIGNATION,
        ];

        return view('member.profile.edit', [
            'fields' => $fields,
            'values' => $profile->read($member),
            'options' => array_map(
                fn (string $field) => MasterOption::optionsFor($lists[$field], $member->getAttribute($field)),
                array_combine($keys = array_values(array_intersect($fields, array_keys($lists))), $keys),
            ),
        ]);
    }

    public function update(ProfileUpdateRequest $request, MemberManagementService $members): RedirectResponse
    {
        $member = $this->member($request);
        if ($member === null) {
            return redirect()->route('member.application.show');
        }

        try {
            $changed = $members->correctOwn($member, $request->validated(), $this->user($request));
        } catch (AdminActionDenied $e) {
            return redirect()->route('member.profile.edit')->with('error', $e->userMessage());
        }

        return redirect()->route('member.profile.show')->with('status', __($changed === [] ? 'members.unchanged' : 'member.profile.saved'));
    }

    private function member(Request $request): ?Member
    {
        return MembershipApplicationService::forUser($this->user($request));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
