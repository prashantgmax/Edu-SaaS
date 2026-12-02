<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Member\ApplicationPersonalRequest;
use App\Models\Member;

/**
 * Profile correction by an administrator: the same field rules as the
 * application, but a required field (C-17) cannot be emptied, and a reason is
 * needed. Authorization: route middleware (MemberPolicy::edit).
 */
class CorrectProfileRequest extends ApplicationPersonalRequest
{
    protected function application(): ?Member
    {
        $member = $this->route('member');

        return $member instanceof Member ? $member : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->enforceRequired(parent::rules()) + ['reason' => ['required', 'string', 'max:1000']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return parent::attributes() + ['reason' => __('members.reason')];
    }
}
