<?php

namespace App\Services\Membership;

use App\Models\Location;
use App\Models\Member;
use App\Models\MemberDocument;

/**
 * What still stands between a Draft and submission. Used by the review page
 * and enforced again by MembershipApplicationService::submit().
 *
 * Required fields come from config eams.registration.required_fields
 * (C-17, proposed: all fifteen). Mobile and email are the verified account
 * details; requiring a WhatsApp-verified mobile is a switch (C-01, BD-34).
 */
final class ApplicationChecklist
{
    /** Field key → how to read it from the application. */
    public const FIELDS = [
        'full_name', 'father_or_husband_name', 'date_of_birth', 'gender', 'address', 'pin_code',
        'education_qualification', 'profession', 'institution_name', 'designation', 'experience_years',
        'profile_photo', 'identity_proof',
    ];

    /**
     * Fields that are required but empty.
     *
     * @return list<string> field keys
     */
    public function missingFields(Member $member): array
    {
        $required = array_intersect(self::FIELDS, (array) config('eams.registration.required_fields', self::FIELDS));
        $address = $member->address;

        $missing = [];
        foreach ($required as $field) {
            $present = match ($field) {
                'gender' => $member->gender_option_id !== null,
                'education_qualification' => $member->education_qualification_option_id !== null,
                'profession' => $member->profession_option_id !== null,
                'designation' => $member->designation_option_id !== null,
                'experience_years' => $member->experience_years !== null,
                'address' => filled($address?->address),
                'pin_code' => filled($address?->pin_code),
                'profile_photo' => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO) !== null,
                'identity_proof' => $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF) !== null,
                default => filled($member->getAttribute($field)),
            };

            if (! $present) {
                $missing[] = $field;
            }
        }

        // C-24: "Other" designation needs its text.
        if ($member->designation_option_id !== null && $member->designation?->code === 'other' && blank($member->designation_other)) {
            $missing[] = 'designation_other';
        }

        return array_values(array_unique($missing));
    }

    /**
     * Every reason the application cannot be submitted yet, as translation keys.
     *
     * @return list<string>
     */
    public function blockers(Member $member): array
    {
        $blockers = array_map(fn (string $field) => "membership.checklist.missing.{$field}", $this->missingFields($member));

        $plan = $member->membershipPlan;
        if ($plan === null) {
            $blockers[] = 'membership.checklist.plan_missing';
        } elseif (! $plan->is_active) {
            $blockers[] = 'membership.checklist.plan_inactive';
        } elseif (! RegistrationPayment::isSatisfied($member)) {
            $blockers[] = RegistrationPayment::status($member) === RegistrationPayment::PENDING
                ? 'membership.checklist.payment_pending'
                : 'membership.checklist.payment_required';
        }

        if (config('eams.registration.require_verified_mobile') && $member->user?->mobile_verified_at === null) {
            $blockers[] = 'membership.checklist.mobile_unverified';
        }

        $pin = $member->address?->pin_code;
        if (filled($pin) && config('eams.registration.unknown_pin') === 'reject' && Location::lookupPin((string) $pin)->isEmpty()) {
            $blockers[] = 'membership.checklist.pin_unknown';
        }

        return $blockers;
    }
}
