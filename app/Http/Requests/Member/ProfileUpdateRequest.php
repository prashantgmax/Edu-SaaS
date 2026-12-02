<?php

namespace App\Http\Requests\Member;

use App\Services\Membership\MemberManagementService;

/**
 * A member's own profile edit: only the fields the organization opened
 * (BD-07, none by default), with the same rules as the application.
 */
class ProfileUpdateRequest extends ApplicationPersonalRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_intersect_key(
            $this->enforceRequired(parent::rules()),
            array_flip(MemberManagementService::selfEditableFields()),
        );
    }
}
