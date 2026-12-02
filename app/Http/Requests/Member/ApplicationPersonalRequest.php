<?php

namespace App\Http\Requests\Member;

use App\Models\Location;
use App\Models\MasterOption;
use App\Models\Member;
use App\Rules\PersonName;
use App\Rules\SafeLabel;
use App\Services\Membership\MembershipApplicationService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Personal information step (SRS §4.1 fields 1–4 and 7–13). A Draft may be
 * saved incomplete, so every field is optional here but always validated
 * when filled; completeness is checked on submission (C-17).
 */
class ApplicationPersonalRequest extends FormRequest
{
    /** Form field → key in eams.registration.required_fields. */
    private const REQUIRED_KEYS = [
        'gender_option_id' => 'gender',
        'education_qualification_option_id' => 'education_qualification',
        'profession_option_id' => 'profession',
        'designation_option_id' => 'designation',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['full_name', 'father_or_husband_name', 'institution_name', 'designation_other', 'pin_code', 'experience_years', 'date_of_birth'] as $key) {
            if (is_string($this->input($key))) {
                $data[$key] = trim((string) preg_replace('/\s+/u', ' ', $this->input($key)));
            }
        }
        if (is_string($this->input('address'))) {
            $data['address'] = trim(str_replace("\r\n", "\n", $this->input('address')));
        }

        $this->merge($data);
    }

    protected function application(): ?Member
    {
        return MembershipApplicationService::forUser($this->user());
    }

    /**
     * Active values of a master list, plus the value already saved on this
     * application (kept even if it was deactivated since).
     */
    private function optionRule(string $type, string $column): In
    {
        $current = $this->application()?->getAttribute($column);

        return Rule::in(MasterOption::optionsFor($type, $current === null ? null : (int) $current)->pluck('id')->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $otherId = MasterOption::query()->where('type', MasterOption::TYPE_DESIGNATION)->where('code', 'other')->value('id');

        $pinKnown = function (string $attribute, mixed $value, Closure $fail): void {
            if (config('eams.registration.unknown_pin') === 'reject' && Location::lookupPin((string) $value)->isEmpty()) {
                $fail(__('membership.application.pin_unknown_rejected'));
            }
        };

        return [
            'full_name' => ['nullable', 'string', 'max:150', new PersonName],
            'father_or_husband_name' => ['nullable', 'string', 'max:150', new PersonName],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:'.config('eams.registration.date_of_birth_after', '1900-01-01')],
            'gender_option_id' => ['nullable', 'integer', $this->optionRule(MasterOption::TYPE_GENDER, 'gender_option_id')],
            'address' => ['nullable', 'string', 'max:500', 'regex:/^(?:[^\p{Cc}]|\n)*$/u'],
            'pin_code' => ['nullable', 'string', 'regex:'.Location::PIN_PATTERN, $pinKnown],
            'education_qualification_option_id' => ['nullable', 'integer', $this->optionRule(MasterOption::TYPE_EDUCATION_QUALIFICATION, 'education_qualification_option_id')],
            'profession_option_id' => ['nullable', 'integer', $this->optionRule(MasterOption::TYPE_PROFESSION, 'profession_option_id')],
            'institution_name' => ['nullable', 'string', 'max:200', new SafeLabel],
            'designation_option_id' => ['nullable', 'integer', $this->optionRule(MasterOption::TYPE_DESIGNATION, 'designation_option_id')],
            'designation_other' => array_filter([
                $otherId !== null ? Rule::requiredIf(fn () => (int) $this->input('designation_option_id') === (int) $otherId) : null,
                'nullable', 'string', 'max:150', new SafeLabel,
            ]),
            'experience_years' => ['nullable', 'integer', 'between:0,'.(int) config('eams.registration.experience_max_years', 60)],
        ];
    }

    /**
     * The same rules for a submitted record: a required field (C-17) can no
     * longer be emptied.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function enforceRequired(array $rules): array
    {
        $required = (array) config('eams.registration.required_fields', []);

        foreach ($rules as $field => $fieldRules) {
            if (in_array(self::REQUIRED_KEYS[$field] ?? $field, $required, true)) {
                $rules[$field] = ['required', ...array_filter($fieldRules, fn (mixed $rule): bool => $rule !== 'nullable')];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'full_name' => __('membership.fields.full_name'),
            'father_or_husband_name' => __('membership.fields.father_or_husband_name'),
            'date_of_birth' => __('membership.fields.date_of_birth'),
            'gender_option_id' => __('membership.fields.gender'),
            'address' => __('membership.fields.address'),
            'pin_code' => __('membership.fields.pin_code'),
            'education_qualification_option_id' => __('membership.fields.education_qualification'),
            'profession_option_id' => __('membership.fields.profession'),
            'institution_name' => __('membership.fields.institution_name'),
            'designation_option_id' => __('membership.fields.designation'),
            'designation_other' => __('membership.fields.designation_other'),
            'experience_years' => __('membership.fields.experience_years'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin_code.regex' => __('membership.application.pin_format'),
            'address.regex' => __('membership.application.address_format'),
            'date_of_birth.before' => __('membership.application.dob_past'),
        ];
    }
}
