<?php

namespace App\Http\Requests\Admin;

use App\Models\MembershipPlan;
use App\Rules\SafeLabel;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / edit a membership plan (SRS §7). Every value is entered by the
 * administrator: nothing has a default amount. Fees may be 0 ("if fee
 * applies"); validity may be left blank (not defined, C-12).
 */
class MembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('plans.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['code', 'name_en', 'name_hi', 'description_en', 'description_hi', 'registration_fee', 'renewal_fee', 'validity_months'] as $key) {
            if (is_string($this->input($key))) {
                $data[$key] = trim($this->input($key));
            }
        }
        if (isset($data['code'])) {
            $data['code'] = mb_strtolower($data['code']);
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $money = function (string $attribute, mixed $value, Closure $fail): void {
            if (! Money::isValid($value)) {
                $fail('validation.money')->translate();
            }
        };

        $rules = [
            'name_en' => ['required', 'string', 'max:150', new SafeLabel],
            'name_hi' => ['required', 'string', 'max:150', new SafeLabel],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_hi' => ['nullable', 'string', 'max:2000'],
            'registration_fee' => ['required', 'string', $money],
            'renewal_fee' => ['required', 'string', $money],
            'validity_months' => ['nullable', 'integer', 'between:1,1200'],
            'sort_order' => ['nullable', 'integer', 'between:0,65535'],
        ];

        if ($this->route('plan') === null) {
            // Unique across deleted plans too: the code is copied onto memberships.
            $rules['code'] = ['required', 'string', 'regex:'.MembershipPlan::CODE_PATTERN, Rule::unique('membership_plans', 'code')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('admin.plans.code'),
            'name_en' => __('admin.plans.name_en'),
            'name_hi' => __('admin.plans.name_hi'),
            'description_en' => __('admin.plans.description_en'),
            'description_hi' => __('admin.plans.description_hi'),
            'registration_fee' => __('admin.plans.registration_fee'),
            'renewal_fee' => __('admin.plans.renewal_fee'),
            'validity_months' => __('admin.plans.validity_months'),
            'sort_order' => __('admin.common.sort_order'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('admin.plans.code_format'),
            'code.unique' => __('admin.plans.code_taken'),
        ];
    }
}
