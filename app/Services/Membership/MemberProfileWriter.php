<?php

namespace App\Services\Membership;

use App\Models\Location;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberAddress;

/**
 * Writes the SRS §4.1 profile fields 1–4 and 7–13 of a (locked) member from
 * validated data. Used for the applicant's Draft and for corrections, so both
 * follow the same rules.
 */
final class MemberProfileWriter
{
    /** Form field → column, for the fields stored on members. */
    public const MEMBER_FIELDS = [
        'full_name', 'father_or_husband_name', 'date_of_birth', 'gender_option_id',
        'education_qualification_option_id', 'profession_option_id', 'institution_name',
        'designation_option_id', 'designation_other', 'experience_years',
    ];

    public const ADDRESS_FIELDS = ['address', 'pin_code'];

    /**
     * @param  array<string, mixed>  $data  complete set of fields
     */
    public function write(Member $member, array $data): void
    {
        $values = [];
        foreach (self::MEMBER_FIELDS as $field) {
            $values[$field] = $data[$field] ?? null;
        }

        // C-24: the free text belongs to the designation "other" only.
        $isOther = $values['designation_option_id'] !== null
            && MasterOption::query()->whereKey($values['designation_option_id'])->value('code') === 'other';
        if (! $isOther) {
            $values['designation_other'] = null;
        }

        $member->forceFill($values)->save();

        $pin = $data['pin_code'] ?? null;
        $matches = $pin === null ? collect() : Location::lookupPin((string) $pin);

        $address = MemberAddress::query()
            ->where('member_id', $member->getKey())
            ->where('type', MemberAddress::TYPE_PRIMARY)
            ->first() ?? (new MemberAddress)->forceFill(['member_id' => $member->getKey(), 'type' => MemberAddress::TYPE_PRIMARY]);

        $address->forceFill([
            'address' => $data['address'] ?? null,
            'pin_code' => $pin,
            // C-02: linked only when the PIN maps to exactly one place.
            'location_id' => $matches->count() === 1 ? $matches->first()->getKey() : null,
        ])->save();
    }

    /**
     * The current values, in the same shape as write() takes.
     *
     * @return array<string, mixed>
     */
    public function read(Member $member): array
    {
        $values = [];
        foreach (self::MEMBER_FIELDS as $field) {
            $values[$field] = $member->getAttribute($field);
        }
        $values['date_of_birth'] = $member->date_of_birth?->format('Y-m-d');

        $address = MemberAddress::query()->where('member_id', $member->getKey())->where('type', MemberAddress::TYPE_PRIMARY)->first();
        foreach (self::ADDRESS_FIELDS as $field) {
            $values[$field] = $address?->getAttribute($field);
        }

        return $values;
    }

    /**
     * Values readable in the audit log: master values by their English label.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function readable(array $values): array
    {
        foreach ($values as $field => $value) {
            if (str_ends_with($field, '_option_id') && $value !== null) {
                $values[$field] = MasterOption::withTrashed()->whereKey($value)->value('name_en') ?? $value;
            }
        }

        return $values;
    }
}
